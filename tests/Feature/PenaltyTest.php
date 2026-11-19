<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PenaltyTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_marks_a_penalty_paid_then_unpaid(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $habit = $user->habits()->create(['name' => 'Read', 'color' => '#000000', 'consequence' => 'no phone tonight']);

        $this->postJson("/api/habits/{$habit->id}/penalties/toggle", ['date' => '2026-11-17'])
            ->assertOk()->assertJsonPath('paid', true);
        $this->assertDatabaseHas('habit_penalties', ['habit_id' => $habit->id, 'missed_on' => '2026-11-17']);

        $this->postJson("/api/habits/{$habit->id}/penalties/toggle", ['date' => '2026-11-17'])
            ->assertOk()->assertJsonPath('paid', false);
        $this->assertDatabaseMissing('habit_penalties', ['habit_id' => $habit->id]);
    }

    public function test_other_users_cannot_toggle_a_penalty(): void
    {
        $owner = User::factory()->create();
        $habit = $owner->habits()->create(['name' => 'Read', 'color' => '#000000']);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/habits/{$habit->id}/penalties/toggle", ['date' => '2026-11-17'])
            ->assertForbidden();
    }

    public function test_index_includes_paid_penalty_dates(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $habit = $user->habits()->create(['name' => 'Read', 'color' => '#000000']);
        $habit->penalties()->create(['missed_on' => '2026-11-17']);

        $this->getJson('/api/habits')->assertOk()
            ->assertJsonPath('0.penalties.0.missed_on', '2026-11-17');
    }
}
