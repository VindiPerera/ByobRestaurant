<?php

namespace Tests\Feature;

use App\Models\KotVoid;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KotVoidApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cashier;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([RoleSeeder::class, ModuleSeeder::class]);

        $this->admin = $this->makeUser('Admin', ['email' => 'boss@example.com', 'password' => 'secret-pass']);
        $this->cashier = $this->makeUser('Cashier');
        $this->product = Product::create([
            'name' => 'Coca-Cola 400ml',
            'selling_price' => 300,
            'price' => 300,
            'quantity' => 50,
            'is_unlimited_stock' => false,
            'status' => 'active',
        ]);
    }

    private function makeUser(string $role, array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'role_id' => Role::where('name', $role)->value('id'),
            'status' => 'active',
        ]);
    }

    /** A takeaway order holding $quantity of the product, with a KOT sent if $sendKot. */
    private function orderWithItem(int $quantity, bool $sendKot = true): array
    {
        $orderId = $this->postJson('/pos/order', ['order_type' => 'takeaway'])->assertOk()->json('order_id');
        $this->postJson("/pos/order/{$orderId}/item", ['product_id' => $this->product->id, 'quantity' => $quantity])->assertOk();

        if ($sendKot) {
            $this->postJson("/pos/order/{$orderId}/kot")->assertOk();
        }

        return [Order::find($orderId), OrderItem::where('order_id', $orderId)->sole()];
    }

    private function approval(string $password = 'secret-pass'): array
    {
        return ['admin_email' => 'boss@example.com', 'admin_password' => $password];
    }

    public function test_cashier_removes_an_item_not_yet_sent_to_the_kitchen_freely(): void
    {
        $this->actingAs($this->cashier);
        [$order, $item] = $this->orderWithItem(2, sendKot: false);

        $this->deleteJson("/pos/order/{$order->id}/item/{$item->id}")->assertOk();

        $this->assertModelMissing($item);
        $this->assertSame(0, KotVoid::count());
    }

    public function test_cashier_cannot_remove_a_sent_item_without_admin_approval(): void
    {
        $this->actingAs($this->cashier);
        [$order, $item] = $this->orderWithItem(2);

        $this->deleteJson("/pos/order/{$order->id}/item/{$item->id}")
            ->assertStatus(422)->assertJson(['requires_admin_approval' => true]);
        $this->deleteJson("/pos/order/{$order->id}/item/{$item->id}", $this->approval('wrong'))
            ->assertStatus(422)->assertJson(['requires_admin_approval' => true]);

        $this->assertModelExists($item);
        $this->assertSame(48, $this->product->fresh()->quantity);
        $this->assertSame(0, KotVoid::count());
    }

    public function test_manager_credentials_cannot_approve_a_void(): void
    {
        $this->makeUser('Manager', ['email' => 'manager@example.com', 'password' => 'manager-pass']);
        $this->actingAs($this->cashier);
        [$order, $item] = $this->orderWithItem(1);

        $this->deleteJson("/pos/order/{$order->id}/item/{$item->id}", ['admin_email' => 'manager@example.com', 'admin_password' => 'manager-pass'])
            ->assertStatus(422);

        $this->assertModelExists($item);
    }

    public function test_cashier_removes_a_sent_item_with_admin_approval_and_it_is_logged(): void
    {
        $this->actingAs($this->cashier);
        [$order, $item] = $this->orderWithItem(2);

        $this->deleteJson("/pos/order/{$order->id}/item/{$item->id}", $this->approval() + ['void_reason' => 'Customer cancelled'])
            ->assertOk();

        $this->assertModelMissing($item);
        $this->assertSame(50, $this->product->fresh()->quantity);

        $void = KotVoid::sole();
        $this->assertSame(2, $void->quantity);
        $this->assertSame('600.00', $void->amount);
        $this->assertSame('Customer cancelled', $void->reason);
        $this->assertSame($this->cashier->id, $void->voided_by);
        $this->assertSame($this->admin->id, $void->approved_by);
    }

    public function test_cashier_cannot_lower_a_sent_quantity_without_admin_approval(): void
    {
        $this->actingAs($this->cashier);
        [$order, $item] = $this->orderWithItem(3);

        $this->putJson("/pos/order/{$order->id}/item/{$item->id}", ['quantity' => 1])->assertStatus(422);

        $this->assertSame(3, $item->fresh()->quantity);
    }

    public function test_lowering_a_sent_quantity_with_approval_voids_only_the_difference(): void
    {
        $this->actingAs($this->cashier);
        [$order, $item] = $this->orderWithItem(3);

        $this->putJson("/pos/order/{$order->id}/item/{$item->id}", ['quantity' => 1] + $this->approval())->assertOk();

        $this->assertSame(1, $item->fresh()->quantity);
        $this->assertSame(1, $item->fresh()->printed_qty);
        $this->assertSame(2, KotVoid::sole()->quantity);
    }

    public function test_units_added_after_the_kot_can_be_removed_freely(): void
    {
        $this->actingAs($this->cashier);
        [$order, $item] = $this->orderWithItem(2);
        $this->putJson("/pos/order/{$order->id}/item/{$item->id}", ['quantity' => 4])->assertOk();

        // Back down to the 2 the kitchen has: no approval needed.
        $this->putJson("/pos/order/{$order->id}/item/{$item->id}", ['quantity' => 2])->assertOk();
        // Below that: approval needed.
        $this->putJson("/pos/order/{$order->id}/item/{$item->id}", ['quantity' => 1])->assertStatus(422);

        $this->assertSame(2, $item->fresh()->quantity);
        $this->assertSame(0, KotVoid::count());
    }

    public function test_re_adding_a_voided_unit_sends_it_to_the_kitchen_again(): void
    {
        $this->actingAs($this->cashier);
        [$order, $item] = $this->orderWithItem(2);
        $this->putJson("/pos/order/{$order->id}/item/{$item->id}", ['quantity' => 1] + $this->approval())->assertOk();
        $this->putJson("/pos/order/{$order->id}/item/{$item->id}", ['quantity' => 2])->assertOk();

        $this->postJson("/pos/order/{$order->id}/kot")->assertOk()->assertJsonPath('items.0.quantity', 1);
    }

    public function test_cashier_cannot_close_a_table_with_sent_items_without_admin_approval(): void
    {
        $this->actingAs($this->cashier);
        [$order] = $this->orderWithItem(2);

        $this->postJson("/pos/order/{$order->id}/close-table")->assertStatus(422);
        $this->assertNotSame('cancelled', $order->fresh()->status);

        $this->postJson("/pos/order/{$order->id}/close-table", $this->approval())->assertOk();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(2, KotVoid::sole()->quantity);
    }

    public function test_cashier_closes_a_table_with_no_sent_items_freely(): void
    {
        $this->actingAs($this->cashier);
        [$order] = $this->orderWithItem(2, sendKot: false);

        $this->postJson("/pos/order/{$order->id}/close-table")->assertOk();
        $this->assertSame(0, KotVoid::count());
    }

    public function test_admin_voids_sent_items_without_entering_credentials(): void
    {
        $this->actingAs($this->admin);
        [$order, $item] = $this->orderWithItem(2);

        $this->deleteJson("/pos/order/{$order->id}/item/{$item->id}")->assertOk();

        $this->assertSame($this->admin->id, KotVoid::sole()->approved_by);
    }

    public function test_an_item_cannot_be_removed_through_a_different_order(): void
    {
        $this->actingAs($this->cashier);
        [, $item] = $this->orderWithItem(1, sendKot: false);
        [$otherOrder] = $this->orderWithItem(1, sendKot: false);

        $this->deleteJson("/pos/order/{$otherOrder->id}/item/{$item->id}")->assertNotFound();
        $this->assertModelExists($item);
    }
}
