<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OwnershipAndAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_other_users_cannot_update_delete_or_toggle_a_habit(): void
    {
        $owner = User::factory()->create();
        $habit = $owner->habits()->create(['name' => 'Read', 'color' => '#000000']);
        Sanctum::actingAs(User::factory()->create());

        $this->patchJson("/api/habits/{$habit->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->deleteJson("/api/habits/{$habit->id}")->assertForbidden();
        $this->postJson("/api/habits/{$habit->id}/toggle", ['date' => '2026-11-18'])->assertForbidden();

        $this->assertDatabaseHas('habits', ['id' => $habit->id, 'name' => 'Read']);
    }

    public function test_cannot_stack_a_habit_after_another_users_habit(): void
    {
        $other = User::factory()->create();
        $foreign = $other->habits()->create(['name' => 'Theirs', 'color' => '#000000']);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/habits', [
            'name' => 'Mine', 'color' => '#000000', 'stack_after_habit_id' => $foreign->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('stack_after_habit_id');
    }

    public function test_register_returns_a_token_and_login_rejects_a_wrong_password(): void
    {
        $this->postJson('/api/register', [
            'name' => 'New', 'email' => 'new@example.test', 'password' => 'long-enough-pass',
        ])->assertCreated()->assertJsonStructure(['token', 'user']);

        $this->postJson('/api/login', ['email' => 'new@example.test', 'password' => 'not-the-pass'])
            ->assertUnprocessable();
    }

    public function test_logout_revokes_the_token(): void
    {
        $token = $this->postJson('/api/register', [
            'name' => 'Out', 'email' => 'out@example.test', 'password' => 'long-enough-pass',
        ])->json('token');

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        // Check the stored token row: the test client keeps the earlier user, so a second request proves nothing.
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
