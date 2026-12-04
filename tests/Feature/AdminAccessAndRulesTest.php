<?php

namespace Tests\Feature;

use App\Filament\Resources\HabitResource\Pages\EditHabit;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Habit;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Regression tests for the audit fixes: array email, admin self-delete, stacking rules. */
class AdminAccessAndRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_array_email_at_login_is_a_validation_error_not_a_crash(): void
    {
        $this->postJson('/api/login', ['email' => ['a@b.c'], 'password' => 'x'])
            ->assertUnprocessable();
    }

    public function test_only_admins_can_access_the_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertFalse(User::factory()->create(['is_admin' => false])->canAccessPanel($panel));
        $this->assertTrue(User::factory()->create(['is_admin' => true])->canAccessPanel($panel));
    }

    public function test_admin_cannot_delete_their_own_account_but_can_delete_others(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create(['is_admin' => false]);
        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('delete', $admin)
            ->assertTableActionVisible('delete', $other);
    }

    public function test_stacking_loop_is_detected_through_the_model(): void
    {
        $user = User::factory()->create();
        $a = $user->habits()->create(['name' => 'A', 'color' => '#000000']);
        $b = $user->habits()->create(['name' => 'B', 'color' => '#000000', 'stack_after_habit_id' => $a->id]);
        $c = $user->habits()->create(['name' => 'C', 'color' => '#000000', 'stack_after_habit_id' => $b->id]);

        $this->assertTrue($a->wouldLoopIfStackedOn($c->id));
        $this->assertFalse($c->wouldLoopIfStackedOn($a->id));
    }

    public function test_admin_form_rejects_a_stack_loop(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();
        $a = $user->habits()->create(['name' => 'A', 'color' => '#000000']);
        $b = $user->habits()->create(['name' => 'B', 'color' => '#000000', 'stack_after_habit_id' => $a->id]);
        $this->actingAs($admin);

        // B already stacks after A, so making A stack after B closes a loop.
        Livewire::test(EditHabit::class, ['record' => $a->getRouteKey()])
            ->fillForm(['stack_after_habit_id' => $b->id])
            ->call('save')
            ->assertHasFormErrors(['stack_after_habit_id']);
    }

    public function test_admin_form_rejects_a_stack_target_owned_by_someone_else(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $mine = $owner->habits()->create(['name' => 'Mine', 'color' => '#000000']);
        $theirs = $stranger->habits()->create(['name' => 'Theirs', 'color' => '#000000']);
        $this->actingAs($admin);

        Livewire::test(EditHabit::class, ['record' => $mine->getRouteKey()])
            ->fillForm(['stack_after_habit_id' => $theirs->id])
            ->call('save')
            ->assertHasFormErrors(['stack_after_habit_id']);
    }

    public function test_changing_the_owner_clears_the_stack(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->create();
        $newOwner = User::factory()->create();
        $anchor = $owner->habits()->create(['name' => 'Anchor', 'color' => '#000000']);
        $habit = $owner->habits()->create(['name' => 'Follower', 'color' => '#000000', 'stack_after_habit_id' => $anchor->id]);
        $this->actingAs($admin);

        Livewire::test(EditHabit::class, ['record' => $habit->getRouteKey()])
            ->fillForm(['user_id' => $newOwner->id])
            ->assertFormSet(['stack_after_habit_id' => null]);
    }
}
