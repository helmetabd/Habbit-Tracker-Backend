<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** Follow-ups from the system analysis: token revocation, admin guard, password cap, date and loop gaps. */
class AuditFollowUpTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_the_password_signs_out_existing_tokens(): void
    {
        $user = User::factory()->create();
        $user->createToken('one');
        $user->createToken('two');

        $user->update(['password' => 'a-new-password']);

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_is_admin_is_not_in_the_api_payload(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        Sanctum::actingAs($user);

        $this->getJson('/api/me')->assertOk()->assertJsonMissingPath('is_admin');
    }

    public function test_an_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('old')->plainTextToken;
        DB::table('personal_access_tokens')->update(['created_at' => now()->subDays(31)]);

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_admin_cannot_remove_their_own_access_by_submitting_the_form(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->fillForm(['is_admin' => false])
            ->call('save');

        $this->assertTrue($admin->refresh()->is_admin);
    }

    public function test_register_rejects_a_password_longer_than_bcrypt_reads(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Long',
            'email' => 'long@example.test',
            'password' => str_repeat('a', 73),
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_a_completion_for_tomorrow_is_accepted(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $habit = $user->habits()->create(['name' => 'Read', 'color' => '#000000']);

        $this->postJson("/api/habits/{$habit->id}/toggle", ['date' => now()->addDay()->toDateString()])
            ->assertOk()->assertJsonPath('completed', true);
    }

    public function test_a_penalty_for_tomorrow_is_accepted_and_three_days_ahead_is_rejected(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $habit = $user->habits()->create(['name' => 'Read', 'color' => '#000000']);

        $this->postJson("/api/habits/{$habit->id}/penalties/toggle", ['date' => now()->addDay()->toDateString()])
            ->assertOk();
        $this->postJson("/api/habits/{$habit->id}/penalties/toggle", ['date' => now()->addDays(3)->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_history_is_returned_for_400_days_and_not_beyond(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $habit = $user->habits()->create(['name' => 'Read', 'color' => '#000000']);
        $habit->completions()->create(['date' => now()->subDays(400)->toDateString()]);
        $habit->completions()->create(['date' => now()->subDays(401)->toDateString()]);
        $habit->penalties()->create(['missed_on' => now()->subDays(400)->toDateString()]);
        $habit->penalties()->create(['missed_on' => now()->subDays(401)->toDateString()]);

        $this->getJson('/api/habits')->assertOk()
            ->assertJsonCount(1, '0.completions')
            ->assertJsonPath('0.completions.0.date', now()->subDays(400)->toDateString())
            ->assertJsonCount(1, '0.penalties')
            ->assertJsonPath('0.penalties.0.missed_on', now()->subDays(400)->toDateString());
    }

    public function test_a_foreign_stack_target_is_rejected_on_update(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();
        Sanctum::actingAs($user);
        $mine = $user->habits()->create(['name' => 'Mine', 'color' => '#000000']);
        $theirs = $stranger->habits()->create(['name' => 'Theirs', 'color' => '#000000']);

        $this->patchJson("/api/habits/{$mine->id}", ['stack_after_habit_id' => $theirs->id])
            ->assertUnprocessable()->assertJsonValidationErrors('stack_after_habit_id');
    }

    public function test_a_three_habit_stack_loop_is_rejected_through_the_api(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $a = $user->habits()->create(['name' => 'A', 'color' => '#000000']);
        $b = $user->habits()->create(['name' => 'B', 'color' => '#000000', 'stack_after_habit_id' => $a->id]);
        $c = $user->habits()->create(['name' => 'C', 'color' => '#000000', 'stack_after_habit_id' => $b->id]);

        $this->patchJson("/api/habits/{$a->id}", ['stack_after_habit_id' => $c->id])
            ->assertUnprocessable()->assertJsonValidationErrors('stack_after_habit_id');
    }

    public function test_the_right_password_is_still_blocked_while_the_email_is_locked(): void
    {
        Cache::flush();
        User::factory()->create(['email' => 'locked@example.test', 'password' => 'correct-password']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'locked@example.test', 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => 'locked@example.test', 'password' => 'correct-password'])
            ->assertStatus(429);
    }
}
