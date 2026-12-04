<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HabitIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_only_returns_completions_from_the_last_400_days(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $habit = $user->habits()->create(['name' => 'Read', 'color' => '#000000']);

        $habit->completions()->create(['date' => now()->subDays(10)->toDateString()]);
        $habit->completions()->create(['date' => now()->subDays(500)->toDateString()]);

        $this->getJson('/api/habits')->assertOk()
            ->assertJsonCount(1, '0.completions');
    }
}
