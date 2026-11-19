<?php

namespace Tests\Feature;

use App\Models\Habit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BreakHabitTest extends TestCase
{
    use RefreshDatabase;

    public function test_break_habit_is_stored_with_cue_and_replacement(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/habits', [
            'name' => 'Scroll phone in bed',
            'color' => '#ff0000',
            'kind' => 'break',
            'cue' => 'lying down to sleep',
            'replacement' => 'read two pages',
        ])->assertCreated()
          ->assertJsonPath('kind', 'break')
          ->assertJsonPath('replacement', 'read two pages');
    }

    public function test_kind_must_be_build_or_break(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/habits', [
            'name' => 'Something', 'color' => '#ffffff', 'kind' => 'maybe',
        ])->assertUnprocessable()->assertJsonValidationErrors('kind');
    }

    public function test_a_slip_on_a_break_habit_is_a_completion_row(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $habit = $user->habits()->create([
            'name' => 'Snack', 'color' => '#000000', 'kind' => 'break',
        ]);

        $this->postJson("/api/habits/{$habit->id}/toggle", ['date' => '2026-11-18'])
            ->assertOk()->assertJsonPath('completed', true);
        $this->assertDatabaseHas('habit_completions', ['habit_id' => $habit->id, 'date' => '2026-11-18']);
    }
}
