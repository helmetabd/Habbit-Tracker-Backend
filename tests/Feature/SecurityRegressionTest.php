<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Regression tests from the red-team run (finding 1: token expiry, finding 2: login limits).
 * If one of these fails, the defence it guards has regressed.
 */
class SecurityRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_token_older_than_thirty_days_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'correct-password']);
        $token = $user->createToken('redteam')->plainTextToken;

        PersonalAccessToken::query()->update(['created_at' => now()->subDays(31)]);

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_fresh_token_is_accepted(): void
    {
        $user = User::factory()->create(['password' => 'correct-password']);
        $token = $user->createToken('redteam')->plainTextToken;

        $this->withToken($token)->getJson('/api/me')->assertOk();
    }

    public function test_email_case_and_whitespace_share_one_login_limit(): void
    {
        Cache::flush();

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$i}"])
                ->postJson('/api/login', ['email' => 'padded@example.test', 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        // Different case and padding must hit the same bucket, not reset it.
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.99'])
            ->postJson('/api/login', ['email' => '  PADDED@example.test ', 'password' => 'wrong'])
            ->assertStatus(429);
    }

    public function test_per_ip_limit_applies_across_different_emails(): void
    {
        Cache::flush();

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.1'])
                ->postJson('/api/login', ['email' => "spray{$i}@example.test", 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.1'])
            ->postJson('/api/login', ['email' => 'spray5@example.test', 'password' => 'wrong'])
            ->assertStatus(429);
    }
}
