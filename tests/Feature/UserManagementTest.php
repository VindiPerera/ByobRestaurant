<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([RoleSeeder::class, ModuleSeeder::class]);
    }

    private function makeUser(string $role, string $status = 'active'): User
    {
        $user = User::factory()->create([
            'role_id' => Role::where('name', $role)->value('id'),
            'status' => $status,
            'password' => 'secret-123',
        ]);
        Employee::create(['user_id' => $user->id]);

        return $user;
    }

    private function payload(string $role, array $overrides = []): array
    {
        return $overrides + [
            'name' => 'New Person',
            'email' => 'new@example.com',
            'password' => 'secret-123',
            'password_confirmation' => 'secret-123',
            'phone' => null, 'address' => null, 'city' => null, 'state' => null,
            'postal_code' => null, 'hire_date' => null, 'salary' => null,
            'status' => 'active',
            'role_id' => Role::where('name', $role)->value('id'),
        ];
    }

    private function newPassword(): array
    {
        return ['password' => 'changed-123', 'password_confirmation' => 'changed-123'];
    }

    public function test_cashier_cannot_reach_user_management(): void
    {
        $admin = $this->makeUser('Admin');
        $cashier = $this->makeUser('Cashier');

        $this->actingAs($cashier)->get('/employees')->assertForbidden();
        $this->actingAs($cashier)->post('/employees', $this->payload('Admin'))->assertForbidden();
        $this->actingAs($cashier)->post("/users/{$admin->id}/update-password", $this->newPassword())->assertForbidden();
    }

    public function test_manager_cannot_create_or_change_admins(): void
    {
        $admin = $this->makeUser('Admin');
        $manager = $this->makeUser('Manager');

        $this->actingAs($manager)->get('/employees')->assertOk()->assertSee('Admin only');
        $this->actingAs($manager)->post('/employees', $this->payload('Admin'))->assertSessionHasErrors('role_id');
        $this->actingAs($manager)->get("/employees/{$admin->employee->id}/edit")->assertForbidden();
        $this->actingAs($manager)->delete("/employees/{$admin->employee->id}")->assertForbidden();
        $this->actingAs($manager)->post("/users/{$admin->id}/update-password", $this->newPassword())->assertForbidden();
    }

    public function test_admin_can_create_update_and_delete_a_user(): void
    {
        $admin = $this->makeUser('Admin');
        $this->actingAs($admin)->get('/employees/create')->assertOk();
        $this->actingAs($admin)->post('/employees', $this->payload('Cashier'))->assertSessionHasNoErrors();

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->actingAs($admin)->get("/employees/{$user->employee->id}/edit")->assertOk();
        $this->actingAs($admin)->put("/employees/{$user->employee->id}", $this->payload('Manager', ['status' => 'inactive']))
            ->assertSessionHasNoErrors();
        $this->assertSame('inactive', $user->fresh()->status);

        $this->actingAs($admin)->delete("/employees/{$user->employee->id}")->assertSessionHas('success');
        $this->assertModelMissing($user);
    }

    public function test_user_cannot_delete_deactivate_or_demote_themselves(): void
    {
        $admin = $this->makeUser('Admin');
        $url = "/employees/{$admin->employee->id}";

        $this->actingAs($admin)->delete($url)->assertSessionHas('error');
        $this->actingAs($admin)->put($url, $this->payload('Cashier', ['status' => 'inactive']))
            ->assertSessionHasErrors(['role_id', 'status']);
        $this->assertModelExists($admin);
    }

    public function test_user_with_activity_cannot_be_deleted(): void
    {
        $admin = $this->makeUser('Admin');
        $cashier = $this->makeUser('Cashier');
        Shift::create(['user_id' => $cashier->id, 'started_at' => now()]);

        $this->actingAs($admin)->delete("/employees/{$cashier->employee->id}")->assertSessionHas('error');
        $this->assertModelExists($cashier);
    }

    public function test_changing_own_password_keeps_you_signed_in(): void
    {
        $admin = $this->makeUser('Admin');
        $this->post('/login', ['email' => $admin->email, 'password' => 'secret-123']);

        $this->post("/users/{$admin->id}/update-password", $this->newPassword())->assertSessionHas('success');

        $this->get('/employees')->assertOk();
        $this->assertTrue(Hash::check('changed-123', $admin->fresh()->password));
    }

    public function test_inactive_user_cannot_sign_in_or_stay_signed_in(): void
    {
        $user = $this->makeUser('Admin', 'inactive');

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($user)->get('/employees')->assertRedirect('/login');
        $this->assertGuest();
    }
}
