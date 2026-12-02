<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([RoleSeeder::class, ModuleSeeder::class]);

        $this->admin = $this->makeUser('Admin', ['email' => 'boss@example.com', 'password' => 'secret-pass']);
    }

    private function makeUser(string $role, array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'role_id' => Role::where('name', $role)->value('id'),
            'status' => 'active',
        ]);
    }

    private function openShiftFor(User $user): Shift
    {
        return Shift::create(['user_id' => $user->id, 'status' => 'active', 'started_at' => now(), 'opening_balance' => 0]);
    }

    public function test_admin_starts_and_closes_a_shift_without_extra_credentials(): void
    {
        $this->actingAs($this->admin);

        $this->postJson('/shifts/start', ['opening_balance' => 100])->assertOk();
        $shift = Shift::firstWhere('user_id', $this->admin->id);
        $this->assertSame($this->admin->id, $shift->opened_by);

        $this->postJson('/shifts/close', ['shift_id' => $shift->id, 'actual_total' => 100])->assertOk();
        $this->assertSame('closed', $shift->fresh()->status);
        $this->assertSame($this->admin->id, $shift->fresh()->closed_by);
    }

    public function test_cashier_cannot_start_a_shift_without_admin_credentials(): void
    {
        $this->actingAs($this->makeUser('Cashier'));

        $this->postJson('/shifts/start', ['opening_balance' => 100])
            ->assertStatus(422)->assertJsonValidationErrors(['admin_email', 'admin_password']);
        $this->assertSame(0, Shift::count());
    }

    public function test_cashier_cannot_start_a_shift_with_a_wrong_password(): void
    {
        $this->actingAs($this->makeUser('Cashier'));

        $this->postJson('/shifts/start', ['admin_email' => 'boss@example.com', 'admin_password' => 'wrong'])
            ->assertStatus(422)->assertJsonValidationErrors('admin_password');
        $this->assertSame(0, Shift::count());
    }

    public function test_non_admin_credentials_do_not_approve_a_shift(): void
    {
        $this->makeUser('Manager', ['email' => 'manager@example.com', 'password' => 'manager-pass']);
        $this->actingAs($this->makeUser('Cashier'));

        $this->postJson('/shifts/start', ['admin_email' => 'manager@example.com', 'admin_password' => 'manager-pass'])
            ->assertStatus(422);
        $this->assertSame(0, Shift::count());
    }

    public function test_inactive_admin_cannot_approve_a_shift(): void
    {
        $this->admin->update(['status' => 'inactive']);
        $this->actingAs($this->makeUser('Cashier'));

        $this->postJson('/shifts/start', ['admin_email' => 'boss@example.com', 'admin_password' => 'secret-pass'])
            ->assertStatus(422);
        $this->assertSame(0, Shift::count());
    }

    public function test_manager_also_needs_admin_approval(): void
    {
        $this->actingAs($this->makeUser('Manager'));

        $this->postJson('/shifts/start')->assertStatus(422);
        $this->assertSame(0, Shift::count());
    }

    public function test_cashier_starts_a_shift_with_admin_approval(): void
    {
        $cashier = $this->makeUser('Cashier');
        $this->actingAs($cashier);

        $this->postJson('/shifts/start', ['opening_balance' => 50, 'admin_email' => 'boss@example.com', 'admin_password' => 'secret-pass'])
            ->assertOk();

        $shift = Shift::sole();
        $this->assertSame($cashier->id, $shift->user_id);
        $this->assertSame($this->admin->id, $shift->opened_by);
    }

    public function test_cashier_cannot_close_a_shift_without_admin_approval(): void
    {
        $cashier = $this->makeUser('Cashier');
        $shift = $this->openShiftFor($cashier);
        $this->actingAs($cashier);

        $this->postJson('/shifts/close', ['shift_id' => $shift->id, 'actual_total' => 0])->assertStatus(422);
        $this->postJson('/shifts/close', ['shift_id' => $shift->id, 'actual_total' => 0, 'admin_email' => 'boss@example.com', 'admin_password' => 'nope'])
            ->assertStatus(422);

        $this->assertSame('active', $shift->fresh()->status);
    }

    public function test_cashier_closes_a_shift_with_admin_approval(): void
    {
        $cashier = $this->makeUser('Cashier');
        $shift = $this->openShiftFor($cashier);
        $this->actingAs($cashier);

        $this->postJson('/shifts/close', ['shift_id' => $shift->id, 'actual_total' => 0, 'admin_email' => 'boss@example.com', 'admin_password' => 'secret-pass'])
            ->assertOk();

        $this->assertSame('closed', $shift->fresh()->status);
        $this->assertSame($this->admin->id, $shift->fresh()->closed_by);
    }

    public function test_repeated_wrong_admin_passwords_are_locked_out(): void
    {
        $this->actingAs($this->makeUser('Cashier'));
        $bad = ['admin_email' => 'boss@example.com', 'admin_password' => 'wrong'];

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/shifts/start', $bad)->assertStatus(422);
        }

        // Even the right password is refused until the lockout ends.
        $this->postJson('/shifts/start', ['admin_password' => 'secret-pass'] + $bad)->assertStatus(429);
        $this->assertSame(0, Shift::count());
    }

    public function test_shifts_page_asks_cashier_for_admin_credentials(): void
    {
        $this->actingAs($this->makeUser('Cashier'));

        $this->get('/shifts')->assertOk()->assertSee('Admin approval required', false);
    }

    public function test_shifts_page_does_not_ask_admin_for_credentials(): void
    {
        $this->actingAs($this->admin);

        $this->get('/shifts')->assertOk()->assertDontSee('Admin approval required', false);
    }
}
