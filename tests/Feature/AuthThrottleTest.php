<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AuthThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        Cache::flush();
        User::factory()->create(['email' => 'throttle@example.test', 'password' => 'correct-password']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'throttle@example.test', 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => 'throttle@example.test', 'password' => 'wrong'])
            ->assertStatus(429);
    }

    public function test_login_limit_for_one_email_holds_across_ip_addresses(): void
    {
        Cache::flush();
        User::factory()->create(['email' => 'spread@example.test', 'password' => 'correct-password']);

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->postJson('/api/login', ['email' => 'spread@example.test', 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        // A new IP is not enough: the per-email limit still applies.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->postJson('/api/login', ['email' => 'spread@example.test', 'password' => 'wrong'])
            ->assertStatus(429);
    }

    public function test_a_token_issued_today_still_works(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('fresh')->plainTextToken;

        $this->withToken($token)->getJson('/api/me')->assertOk();
    }
}
