<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SplitPaymentReportTest extends TestCase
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

        // Cash 1,000, Card 500, and one split bill of 1,450: 1,000 cash + 450 card.
        $this->paidOrder(1000, 'cash');
        $this->paidOrder(500, 'card');
        $this->paidOrder(1450, 'mixed', ['split_method1' => 'cash', 'split_amount1' => 1000, 'split_method2' => 'card', 'split_amount2' => 450]);
    }

    private function paidOrder(float $total, string $method, array $extra = []): Order
    {
        return Order::create($extra + [
            'order_number' => 'ORD-' . Str::random(8),
            'user_id' => auth()->id(),
            'order_type' => 'takeaway',
            'status' => 'completed',
            'subtotal' => $total,
            'total' => $total,
            'payment_method' => $method,
            'amount_paid' => $total,
        ]);
    }

    public function test_split_payment_is_counted_under_its_real_methods(): void
    {
        $rows = Order::paymentBreakdown(Order::where('status', 'completed'))->keyBy('payment_method');

        $this->assertEqualsCanonicalizing(['cash', 'card'], $rows->keys()->all());
        $this->assertEquals(2000, $rows['cash']->total_revenue);
        $this->assertSame(2, $rows['cash']->order_count);
        $this->assertEquals(950, $rows['card']->total_revenue);
        $this->assertSame(2, $rows['card']->order_count);
    }

    public function test_breakdown_total_still_matches_sales(): void
    {
        $this->assertEquals(
            Order::where('status', 'completed')->sum('total'),
            Order::paymentBreakdown(Order::where('status', 'completed'))->sum('total_revenue')
        );
    }

    public function test_split_with_both_parts_on_the_same_method_is_one_method(): void
    {
        $order = $this->paidOrder(300, 'mixed', ['split_method1' => 'card', 'split_amount1' => 100, 'split_method2' => 'card', 'split_amount2' => 200]);

        $this->assertSame([['method' => 'card', 'amount' => 300.0]], $order->paymentParts());
    }

    public function test_payment_breakdown_json_has_no_mixed_row(): void
    {
        $response = $this->getJson('/reports/payment-breakdown')->assertOk();

        $methods = collect($response->json('breakdown'))->keyBy('method');
        $this->assertArrayNotHasKey('mixed', $methods->all());
        $this->assertEquals(2000, $methods['cash']['total_revenue']);
        $this->assertEquals(950, $methods['card']['total_revenue']);
        $this->assertSame(3, $response->json('total_count'));
        $this->assertEqualsWithDelta(100, $methods->sum('pct'), 1); // rounding
    }

    public function test_reports_page_shows_split_parts_instead_of_mixed(): void
    {
        $this->get('/reports')->assertOk()
            ->assertDontSee('Mixed')
            ->assertSee('1,000.00')
            ->assertSee('450.00');
    }

    public function test_sales_table_and_pdfs_render(): void
    {
        $this->get('/reports/sales')->assertOk()->assertDontSee('Mixed');
        $this->get('/reports/export/sales-pdf')->assertOk();
        $this->get('/reports/export/combined-pdf')->assertOk();
        $this->get('/reports/export/sales-range-pdf')->assertOk();
    }
}
