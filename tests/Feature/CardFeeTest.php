<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CardFeeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([RoleSeeder::class, ModuleSeeder::class]);

        $this->actingAs(User::factory()->create([
            'role_id' => Role::where('name', 'Admin')->value('id'),
            'status' => 'active',
        ]));
    }

    /** A takeaway order with one 1,450.00 item. */
    private function order(): Order
    {
        $product = Product::create([
            'name' => 'Chicken Fried Rice', 'selling_price' => 1450, 'price' => 1450,
            'quantity' => 0, 'is_unlimited_stock' => true, 'status' => 'active',
        ]);
        $orderId = $this->postJson('/pos/order', ['order_type' => 'takeaway'])->assertOk()->json('order_id');
        $this->postJson("/pos/order/{$orderId}/item", ['product_id' => $product->id, 'quantity' => 1])->assertOk();

        return Order::find($orderId);
    }

    public function test_card_payment_adds_three_percent_that_is_not_in_the_sales_total(): void
    {
        $order = $this->order();

        $this->postJson("/pos/order/{$order->id}/pay", ['payment_method' => 'card', 'amount_paid' => 1450])
            ->assertOk()
            ->assertJson(['total' => 1450, 'card_fee_amount' => 43.5, 'amount_payable' => 1493.5, 'amount_paid' => 1493.5]);

        $order->refresh();
        $this->assertEquals(1450, $order->total);
        $this->assertEquals(43.5, $order->card_fee_amount);
        $this->assertEquals(1493.5, $order->amount_paid);
        $this->assertEquals(1450, Order::where('status', 'completed')->sum('total'));
        $this->assertEquals(1450, Order::paymentBreakdown(Order::query())->sum('total_revenue'));
    }

    public function test_cash_and_bank_payments_have_no_card_charge(): void
    {
        $cash = $this->order();
        $this->postJson("/pos/order/{$cash->id}/pay", ['payment_method' => 'cash', 'amount_paid' => 2000])
            ->assertOk()->assertJson(['card_fee_amount' => 0, 'change_amount' => 550]);

        $bank = $this->order();
        $this->postJson("/pos/order/{$bank->id}/pay", ['payment_method' => 'bank_transfer', 'amount_paid' => 1450])
            ->assertOk()->assertJson(['card_fee_amount' => 0]);
    }

    public function test_split_payment_charges_only_the_card_part(): void
    {
        $order = $this->order();

        $this->postJson("/pos/order/{$order->id}/pay", [
            'payment_method' => 'split',
            'split_method1' => 'cash', 'split_amount1' => 1000,
            'split_method2' => 'card', 'split_amount2' => 450,
        ])->assertOk()->assertJson(['total' => 1450, 'card_fee_amount' => 13.5, 'amount_paid' => 1463.5]);

        $order->refresh();
        $this->assertEquals(1450, $order->total);
        $this->assertEquals(450, $order->split_amount2); // sales part only, without the charge
        $this->assertEquals(1450, Order::paymentBreakdown(Order::query())->sum('total_revenue'));
    }

    public function test_reprinted_receipt_includes_the_card_charge(): void
    {
        $order = $this->order();
        $this->postJson("/pos/order/{$order->id}/pay", ['payment_method' => 'card', 'amount_paid' => 1450])->assertOk();

        $this->getJson("/pos/order/{$order->id}/receipt/reprint")
            ->assertOk()->assertJson(['total' => 1450, 'card_fee_amount' => 43.5, 'amount_payable' => 1493.5]);
    }

    public function test_shift_close_uses_the_cash_card_and_bank_amounts_entered(): void
    {
        $this->postJson('/shifts/start', ['opening_balance' => 500])->assertOk();
        $shiftId = $this->getJson('/shifts/active')->json('shift.id');

        $card = $this->order();
        $this->postJson("/pos/order/{$card->id}/pay", ['payment_method' => 'card', 'amount_paid' => 1450])->assertOk();
        $split = $this->order();
        $this->postJson("/pos/order/{$split->id}/pay", [
            'payment_method' => 'split',
            'split_method1' => 'cash', 'split_amount1' => 1000,
            'split_method2' => 'card', 'split_amount2' => 450,
        ])->assertOk();

        $this->getJson('/shifts/active')->assertOk()->assertJson(['shift' => [
            'total_sales' => 2900, 'card_sales' => 1900, 'cash_sales' => 1000, 'expected_cash' => 1500,
        ]]);

        $this->postJson('/shifts/close', ['shift_id' => $shiftId, 'cash_total' => 1400, 'card_total' => 1957, 'bank_total' => 50])->assertOk();

        $shift = \App\Models\Shift::find($shiftId);
        $this->assertEquals(1400, $shift->cash_total);
        $this->assertEquals(1900, $shift->card_total); // 1,957 on the machine, minus 3%
        $this->assertEquals(50, $shift->bank_total);
        $this->assertEquals(3350, $shift->actual_total);
        $this->assertEquals(-50, $shift->variance); // expected 500 + 2,900
    }

    public function test_pos_page_knows_the_card_fee_rate(): void
    {
        $this->get('/pos')->assertOk()->assertSee('const CARD_FEE_PERCENT = 3;', false);
    }

    public function test_table_with_a_left_over_open_order_stays_occupied_and_listed(): void
    {
        $table = \App\Models\RestaurantTable::create(['table_number' => '3', 'name' => 'Table 3', 'capacity' => 4, 'status' => 'available', 'section' => 'main']);
        $product = Product::create([
            'name' => 'Fries', 'selling_price' => 100, 'price' => 100,
            'quantity' => 0, 'is_unlimited_stock' => true, 'status' => 'active',
        ]);

        // Two open orders on one table, e.g. started from two screens.
        $first = $this->postJson('/pos/order', ['order_type' => 'dine_in', 'table_id' => $table->id])->json('order_id');
        $this->postJson("/pos/order/{$first}/item", ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        $second = $this->postJson('/pos/order', ['order_type' => 'dine_in', 'table_id' => $table->id])->json('order_id');
        $this->postJson("/pos/order/{$second}/item", ['product_id' => $product->id, 'quantity' => 2])->assertOk();

        // Paying one of them must not free the table while the other is still open.
        $this->postJson("/pos/order/{$second}/pay", ['payment_method' => 'cash', 'amount_paid' => 200])->assertOk();
        $this->assertSame('occupied', $table->fresh()->status);
        $this->getJson('/pos/tables')->assertOk()->assertJsonFragment(['order_id' => $first, 'status' => 'occupied', 'order_items_count' => 1]);

        // Even if the stored status is wrong, a table with an open order is shown as occupied.
        $table->update(['status' => 'available']);
        $this->getJson('/pos/tables')->assertJsonFragment(['order_id' => $first, 'status' => 'occupied']);

        // Once the left-over order is closed the table is free again.
        $this->postJson("/pos/order/{$first}/close-table")->assertOk();
        $this->assertSame('available', $table->fresh()->status);
    }
}
