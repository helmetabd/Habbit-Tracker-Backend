<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StackLoopAndDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_stack_loop_is_rejected(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $a = $user->habits()->create(['name' => 'A', 'color' => '#000000']);
        $b = $user->habits()->create(['name' => 'B', 'color' => '#000000', 'stack_after_habit_id' => $a->id]);

        // B already stacks after A, so making A stack after B closes a loop.
        $this->patchJson("/api/habits/{$a->id}", ['stack_after_habit_id' => $b->id])
            ->assertUnprocessable()->assertJsonValidationErrors('stack_after_habit_id');
    }

    public function test_a_completion_three_days_ahead_is_rejected(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $habit = $user->habits()->create(['name' => 'Read', 'color' => '#000000']);

        $this->postJson("/api/habits/{$habit->id}/toggle", ['date' => now()->addDays(3)->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('date');
    }
}
