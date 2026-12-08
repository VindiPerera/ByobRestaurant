<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Shift;
use App\Models\ShiftTransaction;
use App\Models\OrderItem;
use App\Models\Product;
use App\Http\Controllers\Concerns\RequiresAdminApproval;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShiftController extends Controller
{
    use RequiresAdminApproval;

    public function index()
    {
        $shifts = Shift::where('user_id', auth()->id())
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        $activeShift = Shift::where('user_id', auth()->id())
            ->where('status', 'active')
            ->first();

        $modules = $this->currentUser()->role->modules()->get();

        return view('modules.shifts', [
            'shifts' => $shifts,
            'activeShift' => $activeShift,
            'modules' => $modules,
        ]);
    }

    public function startShift(Request $request)
    {
        $validated = $request->validate([
            'opening_balance' => 'nullable|numeric|min:0',
        ]);

        // Check if user already has active shift
        $existingShift = Shift::where('user_id', auth()->id())
            ->where('status', 'active')
            ->first();

        if ($existingShift) {
            return response()->json([
                'success' => false,
                'message' => 'You already have an active shift. Please close it first.',
            ], 422);
        }

        $admin = $this->approvingAdmin($request, 'start a shift');

        $shift = Shift::create([
            'user_id' => auth()->id(),
            'opened_by' => $admin->id,
            'status' => 'active',
            'started_at' => now(),
            'opening_balance' => $validated['opening_balance'] ?? 0,
        ]);

        return response()->json([
            'success' => true,
            'shift_id' => $shift->id,
            'message' => 'Shift started successfully',
        ]);
    }

    public function getActiveShift()
    {
        $shift = Shift::where('user_id', auth()->id())
            ->where('status', 'active')
            ->first();

        if (!$shift) {
            return response()->json([
                'active' => false,
                'shift' => null,
            ]);
        }

        $openingBalance = (float) ($shift->opening_balance ?? 0);
        $sales = $shift->salesSummary();

        return response()->json([
            'active' => true,
            'shift' => [
                'id' => $shift->id,
                'started_at' => $shift->started_at ? $shift->started_at->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s'),
                'opening_balance' => $openingBalance,
                'total_sales' => $sales['total'],
                'total_discounts' => $sales['discounts'],
                'cash_sales' => $sales['cash'],
                'card_sales' => $sales['card'],
                'bank_sales' => $sales['bank'],
                'expected_cash' => round($openingBalance + $sales['cash'], 2),
                'current_total' => round($openingBalance + $sales['total'], 2),
            ],
        ]);
    }

    public function closeShift(Request $request)
    {
        $validated = $request->validate([
            'shift_id' => 'required|exists:shifts,id',
            'cash_total' => 'required|numeric|min:0',
            'card_total' => 'nullable|numeric|min:0',
            'bank_total' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $shift = Shift::findOrFail($validated['shift_id']);

        if ($shift->user_id !== auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 403);
        }

        if ($shift->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'This shift is not active',
            ], 422);
        }

        $admin = $this->approvingAdmin($request, 'close a shift');

        $openingBalance = (float) ($shift->opening_balance ?? 0);

        // Cash, card and bank amounts are entered by hand. The card amount is the
        // card machine total, so the service charge is taken out of it.
        $sales = $shift->salesSummary();
        $cashTotal = (float) $validated['cash_total'];
        $cardTotal = Order::withoutCardFee((float) ($validated['card_total'] ?? 0));
        $bankTotal = (float) ($validated['bank_total'] ?? 0);
        $actualTotal = round($cashTotal + $cardTotal + $bankTotal, 2);
        $expectedTotal = round($openingBalance + $sales['total'], 2);
        $variance = round($actualTotal - $expectedTotal, 2);

        // Update shift with closing details
        $shift->update([
            'status' => 'closed',
            'closed_by' => $admin->id,
            'ended_at' => now(),
            'closing_balance' => $actualTotal,
            'expected_total' => $expectedTotal,
            'actual_total' => $actualTotal,
            'cash_total' => $cashTotal,
            'card_total' => $cardTotal,
            'bank_total' => $bankTotal,
            'variance' => $variance,
            'notes' => $validated['notes'] ?? null,
        ]);

        // Also update shift_details for detailed records
        DB::table('shift_details')->updateOrInsert(
            ['shift_id' => $shift->id],
            [
                'opening_balance' => $openingBalance,
                'closing_balance' => $actualTotal,
                'expected_total' => $expectedTotal,
                'actual_total' => $actualTotal,
                'variance' => $variance,
                'notes' => $validated['notes'] ?? null,
                'closed_at' => now(),
                'updated_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Shift closed successfully',
        ]);
    }

    public function getShiftDetails(Shift $shift)
    {
        if ($shift->user_id !== auth()->id() && !auth()->user()->role->modules()->where('name', 'Reports')->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 403);
        }

        // Get sales
        $totalSales = DB::table('orders')
            ->where('user_id', $shift->user_id)
            ->where('created_at', '>=', $shift->started_at ?? $shift->created_at)
            ->where('status', 'completed')
            ->sum('total');

        // Get discounts
        $totalDiscounts = DB::table('orders')
            ->where('user_id', $shift->user_id)
            ->where('created_at', '>=', $shift->started_at ?? $shift->created_at)
            ->where('status', 'completed')
            ->sum(DB::raw('COALESCE(discount_amount, 0)'));

        // Get tax
        $totalTax = DB::table('orders')
            ->where('user_id', $shift->user_id)
            ->where('created_at', '>=', $shift->started_at ?? $shift->created_at)
            ->where('status', 'completed')
            ->sum(DB::raw('COALESCE(tax_amount, 0)'));

        $openingBalance = $shift->opening_balance ?? 0;

        return response()->json([
            'shift' => [
                'id' => $shift->id,
                'user_name' => $shift->user->name ?? 'Unknown',
                'started_at' => $shift->started_at ? $shift->started_at->format('Y-m-d H:i:s') : $shift->created_at->format('Y-m-d H:i:s'),
                'ended_at' => $shift->ended_at ? $shift->ended_at->format('Y-m-d H:i:s') : null,
                'opening_balance' => (float) $openingBalance,
                'closing_balance' => (float) $shift->closing_balance,
                'expected_total' => (float) $shift->expected_total,
                'actual_total' => (float) $shift->actual_total,
                'cash_total' => $shift->cash_total === null ? null : (float) $shift->cash_total,
                'card_total' => (float) $shift->card_total,
                'bank_total' => (float) $shift->bank_total,
                'variance' => (float) $shift->variance,
                'notes' => $shift->notes,
                'total_sales' => (float) $totalSales,
                'total_discounts' => (float) $totalDiscounts,
                'total_tax' => (float) $totalTax,
                'status' => $shift->status === 'active' ? 'Active' : 'Closed',
            ],
        ]);
    }

    public function categorySales(Shift $shift)
    {
        if ($shift->user_id !== auth()->id() && !auth()->user()->role->modules()->where('name', 'Reports')->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 403);
        }

        $from = $shift->started_at ?? $shift->created_at;
        $to   = $shift->ended_at ?? now();

        $query = OrderItem::select(
                     'product_name',
                     DB::raw('SUM(order_items.quantity) as total_qty'),
                     DB::raw('SUM(order_items.subtotal) as total_revenue'),
                     DB::raw('MAX(order_items.product_id) as product_id')
                 )
                 ->join('orders', 'orders.id', '=', 'order_items.order_id')
                 ->where('orders.user_id', $shift->user_id)
                 ->where('orders.status', 'completed')
                 ->whereBetween('orders.created_at', [$from, $to])
                 ->groupBy('product_name');

        $rows = $query->get();

        $productIds = $rows->pluck('product_id')->filter()->unique();
        $categoryByProductId = Product::with('category')
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id')
            ->map(fn($p) => $p->category?->name ?? 'Uncategorized');

        $categories = $rows->groupBy(function ($row) use ($categoryByProductId) {
                          return $categoryByProductId->get($row->product_id) ?? 'Uncategorized';
                      })
                      ->map(function ($items, $categoryName) {
                          return [
                              'category' => $categoryName,
                              'items' => $items->map(fn($row) => [
                                  'product_name' => $row->product_name,
                                  'qty'          => (int) $row->total_qty,
                                  'amount'       => (float) $row->total_revenue,
                              ])->values(),
                              'total' => (float) $items->sum('total_revenue'),
                          ];
                      })
                      ->sortBy('category')
                      ->values();

        return response()->json([
            'shift_id'    => $shift->id,
            'from'        => $from->format('d/m/Y H:i'),
            'to'          => $to->format('d/m/Y H:i'),
            'categories'  => $categories,
            'grand_total' => (float) $rows->sum('total_revenue'),
        ]);
    }

    public function recordTransaction(Request $request, Shift $shift)
    {
        if ($shift->user_id !== auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 403);
        }

        $validated = $request->validate([
            'order_id' => 'nullable|exists:orders,id',
            'transaction_type' => 'required|in:sale,discount,refund,adjustment',
            'amount' => 'required|numeric',
            'payment_method' => 'nullable|string',
            'description' => 'nullable|string',
        ]);

        $transaction = ShiftTransaction::create([
            'shift_id' => $shift->id,
            'order_id' => $validated['order_id'] ?? null,
            'transaction_type' => $validated['transaction_type'],
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_method'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'transaction' => $transaction,
        ]);
    }
}
