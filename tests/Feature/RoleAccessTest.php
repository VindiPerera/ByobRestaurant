<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([RoleSeeder::class, ModuleSeeder::class]);
    }

    private function signInAs(string $role): void
    {
        $this->actingAs(User::factory()->create([
            'role_id' => Role::where('name', $role)->value('id'),
            'status' => 'active',
        ]));
    }

    public function test_cashier_can_use_pos_history_and_shifts(): void
    {
        $this->signInAs('Cashier');

        foreach (['/dashboard', '/pos', '/order-history', '/kot-history', '/api/order-history', '/api/kot-history',
            '/shifts', '/shifts/active', '/pos/held-orders', '/customers/search?q=a'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_cashier_cannot_open_management_pages(): void
    {
        $this->signInAs('Cashier');

        foreach (['/employees', '/categories', '/products', '/inventory', '/inventory/adjustments', '/suppliers',
            '/customers', '/wastages', '/wastage', '/reports', '/reports/sales', '/settings', '/qr-menu/admin'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_cashier_dashboard_hides_sales_figures(): void
    {
        $this->signInAs('Cashier');

        $this->get('/dashboard')->assertSee('Order History')->assertDontSee('Total Sales');
    }

    public function test_admin_can_open_every_module(): void
    {
        $this->signInAs('Admin');

        foreach (['/dashboard', '/pos', '/shifts', '/customers', '/categories', '/employees', '/inventory',
            '/suppliers', '/wastage', '/reports', '/settings', '/order-history', '/kot-history'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/dashboard')->assertSee('Total Sales');
    }
}
