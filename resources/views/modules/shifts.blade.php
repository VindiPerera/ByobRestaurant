<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shift & Till Management — Restaurant BYOB</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        .badge-success { @apply bg-green-100 text-green-800 px-3 py-1 rounded-full text-sm font-medium; }
        .badge-danger { @apply bg-red-100 text-red-800 px-3 py-1 rounded-full text-sm font-medium; }
        .badge-warning { @apply bg-yellow-100 text-yellow-800 px-3 py-1 rounded-full text-sm font-medium; }
        .stat-card { @apply bg-white rounded-lg shadow p-6 border-l-4; }
        .stat-card.sales { @apply border-blue-500; }
        .stat-card.discounts { @apply border-orange-500; }
        .stat-card.tax { @apply border-green-500; }
    </style>
    @include('layouts.dark-mode')
</head>
<body class="bg-gray-50">
    @include('layouts.navbar')

    <div class="flex">
        @include('components.sidebar', ['modules' => $modules])

        <div class="flex-1 ml-0 lg:ml-64 pt-20">
            <div class="p-4 lg:p-8">
                <!-- Page Header -->
                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-900 flex items-center space-x-3">
                        <i class="fas fa-clock text-red-600"></i>
                        <span>Shift & Till Management</span>
                    </h1>
                    <p class="text-gray-600 mt-2">Manage your shifts, track till movements, and reconcile accounts</p>
                </div>

                <!-- Active Shift Section -->
                @if($activeShift)
                    <div class="mb-8 bg-gradient-to-r from-green-50 to-emerald-50 border-2 border-green-200 rounded-lg p-6">
                        <div class="flex items-center justify-between mb-6">
                            <div>
                                <h2 class="text-2xl font-bold text-green-900">Active Shift</h2>
                                <p class="text-green-700 mt-1">
                                    <i class="fas fa-check-circle text-green-500"></i>
                                    Started at {{ $activeShift->started_at ? $activeShift->started_at->format('h:i A') : 'Just now' }}
                                </p>
                            </div>
                            <span class="badge-success">
                                <i class="fas fa-circle text-green-500 animate-pulse"></i> ACTIVE
                            </span>
                        </div>

                        <!-- Active Shift Stats -->
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                            <div class="stat-card sales">
                                <p class="text-gray-600 text-sm font-medium">Opening Balance</p>
                                <p class="text-2xl font-bold text-gray-900 mt-2">
                                    Rs. {{ number_format($activeShift->opening_balance ?? 0, 2) }}
                                </p>
                            </div>
                            <div class="stat-card sales">
                                <p class="text-gray-600 text-sm font-medium">Total Sales</p>
                                <p id="activeTotalSales" class="text-2xl font-bold text-blue-600 mt-2">
                                    Rs. 0.00
                                </p>
                            </div>
                            <div class="stat-card discounts">
                                <p class="text-gray-600 text-sm font-medium">Discounts</p>
                                <p id="activeDiscounts" class="text-2xl font-bold text-orange-600 mt-2">
                                    Rs. 0.00
                                </p>
                            </div>
                            <div class="stat-card">
                                <p class="text-gray-600 text-sm font-medium">Expected Total</p>
                                <p id="activeExpectedTotal" class="text-2xl font-bold text-gray-900 mt-2">
                                    Rs. {{ number_format($activeShift->opening_balance, 2) }}
                                </p>
                            </div>
                        </div>

                        <!-- Close Shift Button -->
                        <button onclick="openCloseShiftModal({{ $activeShift->id }})" class="bg-red-600 hover:bg-red-700 text-white font-semibold py-3 px-6 rounded-lg transition flex items-center space-x-2">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Close Shift</span>
                        </button>
                    </div>
                @else
                    <div class="mb-8 bg-blue-50 border-2 border-blue-200 rounded-lg p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <h2 class="text-xl font-bold text-blue-900">No Active Shift</h2>
                                <p class="text-blue-700 mt-1">Start a new shift to begin tracking sales and till movements</p>
                            </div>
                            <button onclick="openStartShiftModal()" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 px-6 rounded-lg transition flex items-center space-x-2">
                                <i class="fas fa-play-circle"></i>
                                <span>Start Shift</span>
                            </button>
                        </div>
                    </div>
                @endif

                <!-- Shift History Section -->
                <div class="mb-8">
                    <h2 class="text-2xl font-bold text-gray-900 mb-6">Shift History</h2>

                    <div class="bg-white rounded-lg shadow overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-gray-100 border-b border-gray-200">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Date & Time</th>
                                        <th class="px-6 py-3 text-left text-sm font-semibold text-gray-900">Duration</th>
                                        <th class="px-6 py-3 text-right text-sm font-semibold text-gray-900">Opening</th>
                                        <th class="px-6 py-3 text-right text-sm font-semibold text-gray-900">Sales</th>
                                        <th class="px-6 py-3 text-right text-sm font-semibold text-gray-900">Expected</th>
                                        <th class="px-6 py-3 text-right text-sm font-semibold text-gray-900">Actual</th>
                                        <th class="px-6 py-3 text-center text-sm font-semibold text-gray-900">Variance</th>
                                        <th class="px-6 py-3 text-center text-sm font-semibold text-gray-900">Status</th>
                                        <th class="px-6 py-3 text-center text-sm font-semibold text-gray-900">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    @forelse($shifts as $shift)
                                        @php
                                            $sales = $shift->transactions()->where('transaction_type', 'sale')->sum('amount');
                                            $startTime = $shift->started_at ?? $shift->created_at;
                                            $duration = $shift->ended_at ? $shift->ended_at->diffForHumans($startTime, ['syntax' => 'long']) : 'Active';
                                        @endphp
                                        <tr class="hover:bg-gray-50 transition">
                                            <td class="px-6 py-4 text-sm">
                                                <div class="font-medium text-gray-900">{{ $startTime->format('M d, Y') }}</div>
                                                <div class="text-gray-600">{{ $startTime->format('h:i A') }} - {{ $shift->ended_at?->format('h:i A') ?? 'Active' }}</div>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-900">{{ $duration }}</td>
                                            <td class="px-6 py-4 text-sm text-right text-gray-900 font-medium">
                                                Rs. {{ number_format($shift->opening_balance, 2) }}
                                            </td>
                                            <td class="px-6 py-4 text-sm text-right text-blue-600 font-medium">
                                                Rs. {{ number_format($sales, 2) }}
                                            </td>
                                            <td class="px-6 py-4 text-sm text-right text-gray-900">
                                                Rs. {{ number_format($shift->expected_total ?? 0, 2) }}
                                            </td>
                                            <td class="px-6 py-4 text-sm text-right text-gray-900 font-medium">
                                                Rs. {{ number_format($shift->actual_total ?? 0, 2) }}
                                            </td>
                                            <td class="px-6 py-4 text-sm text-center font-medium">
                                                @if($shift->variance !== null)
                                                    @if($shift->variance == 0)
                                                        <span class="badge-success"><i class="fas fa-check"></i> Rs. 0.00</span>
                                                    @elseif($shift->variance > 0)
                                                        <span class="badge-success text-green-600">+Rs. {{ number_format($shift->variance, 2) }}</span>
                                                    @else
                                                        <span class="badge-danger">-Rs. {{ number_format(abs($shift->variance), 2) }}</span>
                                                    @endif
                                                @else
                                                    <span class="text-gray-500">—</span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 text-center">
                                                @if($shift->status === 'active')
                                                    <span class="badge-success"><i class="fas fa-circle text-green-500 animate-pulse"></i> Active</span>
                                                @else
                                                    <span class="badge-success"><i class="fas fa-check-circle"></i> Closed</span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 text-center">
                                                <button onclick="viewShiftDetails({{ $shift->id }})" class="text-blue-600 hover:text-blue-900 font-medium transition">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="9" class="px-6 py-8 text-center text-gray-500">
                                                <i class="fas fa-inbox text-4xl mb-4 block opacity-50"></i>
                                                <p>No shifts recorded yet. Start your first shift to begin!</p>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Pagination -->
                    @if($shifts->hasPages())
                        <div class="mt-6">
                            {{ $shifts->links() }}
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Start Shift Modal -->
    <div id="startShiftModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50">
        <div class="bg-white rounded-lg shadow-lg max-w-md w-full mx-4 max-h-[92vh] flex flex-col overflow-hidden">
            <div class="bg-gradient-to-r from-blue-600 to-blue-700 p-6 text-white shrink-0">
                <h2 class="text-2xl font-bold flex items-center space-x-2">
                    <i class="fas fa-play-circle"></i>
                    <span>Start New Shift</span>
                </h2>
                <p class="mt-2 text-blue-100">Optionally enter your opening balance to begin the shift</p>
            </div>

            <form id="startShiftForm" class="p-6 space-y-4 overflow-y-auto">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Opening Balance (Till Float) <span class="text-gray-400 font-normal">— optional</span></label>
                    <div class="relative">
                        <span class="absolute left-3 top-3 text-gray-500 font-semibold">Rs.</span>
                        <input type="number" id="openingBalance" name="opening_balance" step="0.01" min="0"
                            class="w-full pl-12 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                            placeholder="0.00">
                    </div>
                    <p class="mt-1 text-xs text-gray-600">Leave blank to start with Rs. 0.00 as the opening balance</p>
                </div>

                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                    <p class="text-sm text-blue-900">
                        <i class="fas fa-info-circle text-blue-600 mr-2"></i>
                        Your shift will start immediately and all sales will be tracked. You can view and close this shift anytime.
                    </p>
                </div>

                                @unless(auth()->user()->isAdmin())
                <div class="border border-amber-300 bg-amber-50 rounded-lg p-4 space-y-3">
                    <p class="text-sm font-semibold text-amber-900">
                        <i class="fas fa-user-shield text-amber-600 mr-2"></i>Admin approval required to start the shift
                    </p>
                    <input type="email" name="admin_email" required autocomplete="off" placeholder="Admin email"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <input type="password" name="admin_password" required autocomplete="new-password" placeholder="Admin password"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </div>
                @endunless

                <div class="flex gap-3 pt-4">
                    <button type="button" onclick="closeStartShiftModal()" class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-900 font-semibold py-2 px-4 rounded-lg transition">
                        Cancel
                    </button>
                    <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-4 rounded-lg transition">
                        Start Shift
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Close Shift Modal -->
    <div id="closeShiftModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50">
        <div class="bg-white rounded-lg shadow-lg max-w-md w-full mx-4 max-h-[92vh] flex flex-col overflow-hidden">
            <div class="bg-gradient-to-r from-red-600 to-red-700 p-6 text-white shrink-0">
                <h2 class="text-2xl font-bold flex items-center space-x-2">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Close Shift</span>
                </h2>
                <p class="mt-2 text-red-100">Enter the cash, card and bank transfer amounts to reconcile and close the shift</p>
            </div>

            <form id="closeShiftForm" class="p-6 space-y-4 overflow-y-auto">
                @csrf
                <input type="hidden" id="closeShiftId" name="shift_id">

                <div id="closeShiftSummary" class="bg-gray-50 border border-gray-200 rounded-lg p-4 space-y-3">
                    <div class="flex justify-between">
                        <span class="text-gray-600">Opening Balance:</span>
                        <span id="closeSummaryOpening" class="font-semibold text-gray-900">Rs. 0.00</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Total Sales:</span>
                        <span id="closeSummarySales" class="font-semibold text-blue-600">Rs. 0.00</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Expected Cash in Till:</span>
                        <span id="closeSummaryCash" class="font-semibold text-gray-900">Rs. 0.00</span>
                    </div>
                    <div class="border-t border-gray-200 pt-3 flex justify-between">
                        <span class="text-gray-700 font-medium">Expected Total:</span>
                        <span id="closeSummaryExpected" class="font-bold text-gray-900">Rs. 0.00</span>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Cash Amount (counted in till)</label>
                    <div class="relative">
                        <span class="absolute left-3 top-3 text-gray-500 font-semibold">Rs.</span>
                        <input type="number" id="cashTotal" name="cash_total" step="0.01" min="0" required oninput="calculateVariance()"
                            class="w-full pl-12 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent"
                            placeholder="0.00">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Card Amount <span class="text-gray-400 font-normal">— without service charge</span></label>
                    <div class="relative">
                        <span class="absolute left-3 top-3 text-gray-500 font-semibold">Rs.</span>
                        <input type="number" id="cardTotal" name="card_total" step="0.01" min="0" oninput="calculateVariance()"
                            class="w-full pl-12 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent"
                            placeholder="0.00">
                    </div>
                    <p class="mt-1 text-xs text-gray-500">System card sales: <span id="systemCardSales">Rs. 0.00</span></p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Bank Transfer Amount</label>
                    <div class="relative">
                        <span class="absolute left-3 top-3 text-gray-500 font-semibold">Rs.</span>
                        <input type="number" id="bankTotal" name="bank_total" step="0.01" min="0" oninput="calculateVariance()"
                            class="w-full pl-12 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent"
                            placeholder="0.00">
                    </div>
                    <p class="mt-1 text-xs text-gray-500">System bank transfers: <span id="systemBankSales">Rs. 0.00</span></p>
                </div>

                <div id="varianceAlert" class="hidden rounded-lg p-4">
                    <p class="text-sm font-medium flex items-center space-x-2">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span id="varianceText"></span>
                    </p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Notes (Optional)</label>
                    <textarea id="notes" name="notes"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent resize-none"
                        placeholder="Any discrepancies or notes..." rows="2"></textarea>
                </div>

                                @unless(auth()->user()->isAdmin())
                <div class="border border-amber-300 bg-amber-50 rounded-lg p-4 space-y-3">
                    <p class="text-sm font-semibold text-amber-900">
                        <i class="fas fa-user-shield text-amber-600 mr-2"></i>Admin approval required to close the shift
                    </p>
                    <input type="email" name="admin_email" required autocomplete="off" placeholder="Admin email"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent">
                    <input type="password" name="admin_password" required autocomplete="new-password" placeholder="Admin password"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent">
                </div>
                @endunless

                <div class="flex gap-3 pt-4">
                    <button type="button" onclick="closeCloseShiftModal()" class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-900 font-semibold py-2 px-4 rounded-lg transition">
                        Cancel
                    </button>
                    <button type="submit" class="flex-1 bg-red-600 hover:bg-red-700 text-white font-semibold py-2 px-4 rounded-lg transition">
                        Close Shift
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Shift Details Modal -->
    <div id="detailsModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 overflow-y-auto">
        <div class="bg-white rounded-lg shadow-lg max-w-2xl w-full mx-4 my-8">
            <div class="bg-gradient-to-r from-gray-600 to-gray-700 p-6 text-white">
                <h2 class="text-2xl font-bold">Shift Details</h2>
            </div>

            <div id="detailsContent" class="p-6">
                <!-- Loading spinner -->
                <div class="flex justify-center items-center py-8">
                    <i class="fas fa-spinner fa-spin text-3xl text-gray-400"></i>
                </div>
            </div>

            <div class="bg-gray-100 p-6 border-t border-gray-200 flex gap-3">
                <button id="printShiftCategorySalesBtn" onclick="printShiftCategorySales()" class="bg-teal-700 hover:bg-teal-800 text-white font-semibold py-2 px-6 rounded-lg transition">
                    <i class="fas fa-tags mr-1"></i> Category Sales Receipt
                </button>
                <button onclick="closeDetailsModal()" class="bg-gray-600 hover:bg-gray-700 text-white font-semibold py-2 px-6 rounded-lg transition">
                    Close
                </button>
            </div>
        </div>
    </div>

    <script>
        function openStartShiftModal() {
            document.getElementById('startShiftModal').classList.remove('hidden');
        }

        function closeStartShiftModal() {
            document.getElementById('startShiftModal').classList.add('hidden');
        }

        function openCloseShiftModal(shiftId) {
            document.getElementById('closeShiftId').value = shiftId;
            document.getElementById('closeShiftModal').classList.remove('hidden');
            fetchActiveShiftData(shiftId);
        }

        function closeCloseShiftModal() {
            document.getElementById('closeShiftModal').classList.add('hidden');
        }

        let currentDetailsShiftId = null;

        function viewShiftDetails(shiftId) {
            currentDetailsShiftId = shiftId;
            document.getElementById('detailsModal').classList.remove('hidden');
            fetchShiftDetails(shiftId);
        }

        function closeDetailsModal() {
            document.getElementById('detailsModal').classList.add('hidden');
        }

        // ── Thermal receipt printer (80mm) helpers ──
        function escapeHtmlShift(str) {
            const div = document.createElement('div');
            div.textContent = str ?? '';
            return div.innerHTML;
        }

        function printReceiptShift(html) {
            const w = window.open('', '', 'width=400,height=700,toolbar=0,menubar=0,scrollbars=1');
            w.document.write(
                '<!DOCTYPE html><html><head><style>'
                + '@page { size: 80mm auto; margin: 2mm 6mm; }'
                + '* { box-sizing: border-box; font-weight: bold !important; }'
                + 'body { font-family: \'Courier New\', monospace; width: 100%; margin: 0; padding: 0; font-size: 12px; }'
                + 'table { width: 100%; border-collapse: collapse; table-layout: fixed; }'
                + 'td, th { word-break: break-word; overflow-wrap: break-word; }'
                + '</style></head><body>' + html + '</body></html>'
            );
            w.document.close();
            w.focus();
            w.print();
            setTimeout(function() { w.close(); }, 1200);
        }

        // ── Category-wise Sales receipt for a single shift ──
        async function printShiftCategorySales() {
            if (!currentDetailsShiftId) { return; }

            const btn = document.getElementById('printShiftCategorySalesBtn');
            const originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Loading...';

            let d, failed = false;
            try {
                const res = await fetch(`/shifts/${currentDetailsShiftId}/category-sales`);
                d = await res.json();
            } catch (e) {
                failed = true;
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }

            if (failed) {
                alert('Could not load category sales for this shift.');
                return;
            }

            if (!d.categories || !d.categories.length) {
                alert('No sales recorded for this shift.');
                return;
            }

            const now = new Date();
            const dateStr = now.toLocaleDateString('en-GB');
            const timeStr = now.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', hour12: false });

            const sections = d.categories.map(function(cat) {
                const itemRows = cat.items.map(function(item) {
                    return '<tr>'
                        + '<td style="padding:1px 0; vertical-align:top;">' + escapeHtmlShift(item.product_name) + '</td>'
                        + '<td style="text-align:center; padding:1px 0; vertical-align:top; width:15%;">' + item.qty + '</td>'
                        + '<td style="text-align:right; padding:1px 0; vertical-align:top; width:25%;">' + item.amount.toFixed(2) + '</td>'
                        + '</tr>';
                }).join('');

                return '<div style="margin-top:10px;">'
                    + '<div style="font-size:12px;">' + escapeHtmlShift(cat.category.toUpperCase()) + '</div>'
                    + '<div style="border-top:1px dashed #000; margin:3px 0;"></div>'
                    + '<table width="100%" cellspacing="0" cellpadding="0" style="font-size:11px; table-layout:fixed;">'
                    + '<tbody>' + itemRows + '</tbody>'
                    + '</table>'
                    + '<div style="border-top:1px dashed #000; margin-top:3px;"></div>'
                    + '</div>';
            }).join('');

            const html =
                '<div style="text-align:center; padding-bottom:4px;">'
                + '<div style="font-size:14px;">Item Category wise Sales</div>'
                + '<div style="font-size:11px; margin-top:4px;">Shift #' + d.shift_id + '</div>'
                + '<div style="font-size:11px;">' + escapeHtmlShift(d.from) + ' - ' + escapeHtmlShift(d.to) + '</div>'
                + '<div style="font-size:11px; margin-top:4px;">Report Date : ' + dateStr + '</div>'
                + '<div style="font-size:11px;">Report Time : ' + timeStr + '</div>'
                + '</div>'
                + '<div style="border-top:1px dashed #000; margin:4px 0;"></div>'

                + '<table width="100%" cellspacing="0" cellpadding="0" style="font-size:11px; table-layout:fixed;">'
                + '<thead><tr>'
                + '<th style="text-align:left; padding-bottom:2px;">Description</th>'
                + '<th style="text-align:center; padding-bottom:2px; width:15%;">Qty</th>'
                + '<th style="text-align:right; padding-bottom:2px; width:25%;">Amount</th>'
                + '</tr></thead>'
                + '</table>'
                + '<div style="border-top:1px dashed #000; margin:2px 0;"></div>'

                + sections

                + '<div style="text-align:right; font-size:12px; margin-top:6px;">GRAND TOTAL &nbsp; ' + d.grand_total.toFixed(2) + '</div>'
                + '<div style="text-align:center; font-size:11px; margin-top:8px; border-top:1px dashed #000; padding-top:6px;">Printed: ' + now.toLocaleString() + '</div>';

            printReceiptShift(html);
        }

        // Fetch active shift data
        let expectedTotal = null;

        function fetchActiveShiftData(shiftId) {
            expectedTotal = null;
            fetch('{{ route("shifts.active") }}')
                .then(response => response.json())
                .then(data => {
                    if (data.active && data.shift) {
                        const shift = data.shift;
                        const money = value => 'Rs. ' + parseFloat(value).toFixed(2);
                        document.getElementById('closeSummaryOpening').textContent = money(shift.opening_balance);
                        document.getElementById('closeSummarySales').textContent = money(shift.total_sales);
                        document.getElementById('closeSummaryCash').textContent = money(shift.expected_cash);
                        document.getElementById('closeSummaryExpected').textContent = money(shift.current_total);
                        document.getElementById('systemCardSales').textContent = money(shift.card_sales);
                        document.getElementById('systemBankSales').textContent = money(shift.bank_sales);
                        expectedTotal = shift.current_total;
                        calculateVariance();
                    }
                });
        }

        // Cash + card + bank entered by hand, compared with opening balance + sales.
        function calculateVariance() {
            const amount = id => parseFloat(document.getElementById(id).value) || 0;
            const entered = document.getElementById('cashTotal').value !== '';
            const variance = Math.round((amount('cashTotal') + amount('cardTotal') + amount('bankTotal') - expectedTotal) * 100) / 100;
            const varianceAlert = document.getElementById('varianceAlert');
            const varianceText = document.getElementById('varianceText');

            if (expectedTotal === null || !entered || variance === 0) {
                varianceAlert.classList.add('hidden');
                return;
            }

            const over = variance > 0;
            varianceAlert.classList.remove('hidden');
            varianceAlert.classList.add('border');
            ['bg-green-50', 'border-green-200'].forEach(c => varianceAlert.classList.toggle(c, over));
            ['bg-red-50', 'border-red-200'].forEach(c => varianceAlert.classList.toggle(c, !over));
            varianceText.textContent = over
                ? `Over by Rs. ${variance.toFixed(2)}`
                : `Short by Rs. ${Math.abs(variance).toFixed(2)} - Check your transactions`;
        }

        // Fetch and display shift details
        function fetchShiftDetails(shiftId) {
            fetch(`/shifts/${shiftId}`)
                .then(response => response.json())
                .then(data => {
                    const shift = data.shift;
                    const html = `
                        <div class="space-y-6">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <p class="text-gray-600 text-sm">Staff Member</p>
                                    <p class="text-lg font-semibold text-gray-900">${shift.user_name}</p>
                                </div>
                                <div>
                                    <p class="text-gray-600 text-sm">Status</p>
                                    <p class="text-lg font-semibold">
                                        <span class="badge-${shift.status === 'active' ? 'success' : 'success'}">
                                            ${shift.status === 'active' ? 'Active' : 'Closed'}
                                        </span>
                                    </p>
                                </div>
                                <div>
                                    <p class="text-gray-600 text-sm">Started</p>
                                    <p class="text-lg font-semibold text-gray-900">${shift.started_at}</p>
                                </div>
                                <div>
                                    <p class="text-gray-600 text-sm">Ended</p>
                                    <p class="text-lg font-semibold text-gray-900">${shift.ended_at || 'In Progress'}</p>
                                </div>
                            </div>

                            <div class="border-t border-gray-200 pt-6">
                                <h3 class="font-semibold text-gray-900 mb-4">Financial Summary</h3>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div class="bg-gray-50 rounded-lg p-4 border-l-4 border-gray-400">
                                        <p class="text-gray-600 text-sm">Opening Balance</p>
                                        <p class="text-2xl font-bold text-gray-900">Rs. ${parseFloat(shift.opening_balance).toFixed(2)}</p>
                                    </div>
                                    <div class="bg-gray-50 rounded-lg p-4 border-l-4 border-blue-500">
                                        <p class="text-gray-600 text-sm">Total Sales</p>
                                        <p class="text-2xl font-bold text-blue-600">Rs. ${parseFloat(shift.total_sales).toFixed(2)}</p>
                                    </div>
                                    <div class="bg-gray-50 rounded-lg p-4 border-l-4 border-orange-500">
                                        <p class="text-gray-600 text-sm">Total Discounts</p>
                                        <p class="text-2xl font-bold text-orange-600">-Rs. ${parseFloat(shift.total_discounts).toFixed(2)}</p>
                                    </div>
                                    <div class="bg-gray-50 rounded-lg p-4 border-l-4 border-green-500">
                                        <p class="text-gray-600 text-sm">Total Tax</p>
                                        <p class="text-2xl font-bold text-green-600">Rs. ${parseFloat(shift.total_tax).toFixed(2)}</p>
                                    </div>
                                    <div class="bg-gray-50 rounded-lg p-4 border-l-4 border-purple-500 md:col-span-2">
                                        <p class="text-gray-600 text-sm">Expected Total</p>
                                        <p class="text-2xl font-bold text-gray-900">Rs. ${parseFloat(shift.expected_total).toFixed(2)}</p>
                                    </div>
                                    <div class="bg-gray-50 rounded-lg p-4 border-l-4 border-gray-400 md:col-span-2">
                                        <p class="text-gray-600 text-sm">Actual Total</p>
                                        <p class="text-2xl font-bold text-gray-900">Rs. ${parseFloat(shift.actual_total).toFixed(2)}</p>
                                    </div>
                                    ${shift.cash_total !== null ? `
                                    <div class="bg-gray-50 rounded-lg p-4 border-l-4 border-gray-400">
                                        <p class="text-gray-600 text-sm">Cash Counted</p>
                                        <p class="text-2xl font-bold text-gray-900">Rs. ${shift.cash_total.toFixed(2)}</p>
                                    </div>
                                    <div class="bg-gray-50 rounded-lg p-4 border-l-4 border-gray-400">
                                        <p class="text-gray-600 text-sm">Card Sales</p>
                                        <p class="text-2xl font-bold text-gray-900">Rs. ${shift.card_total.toFixed(2)}</p>
                                    </div>` : ''}
                                    ${shift.bank_total > 0 ? `
                                    <div class="bg-gray-50 rounded-lg p-4 border-l-4 border-gray-400 md:col-span-2">
                                        <p class="text-gray-600 text-sm">Bank Transfers</p>
                                        <p class="text-2xl font-bold text-gray-900">Rs. ${shift.bank_total.toFixed(2)}</p>
                                    </div>` : ''}
                                    <div class="bg-gray-50 rounded-lg p-4 border-l-4 ${shift.variance === 0 ? 'border-green-500' : (shift.variance > 0 ? 'border-green-500' : 'border-red-500')} md:col-span-2">
                                        <p class="text-gray-600 text-sm">Variance</p>
                                        <p class="text-2xl font-bold ${shift.variance === 0 ? 'text-green-600' : (shift.variance > 0 ? 'text-green-600' : 'text-red-600')}">
                                            ${shift.variance > 0 ? '+' : ''}Rs. ${parseFloat(shift.variance).toFixed(2)}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            ${shift.notes ? `
                                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                                    <p class="text-sm font-medium text-blue-900 mb-1">Notes</p>
                                    <p class="text-sm text-blue-800">${shift.notes}</p>
                                </div>
                            ` : ''}
                        </div>
                    `;
                    document.getElementById('detailsContent').innerHTML = html;
                });
        }

        // Update active shift stats
        function updateActiveShiftStats() {
            fetch('{{ route("shifts.active") }}')
                .then(response => response.json())
                .then(data => {
                    if (data.active && data.shift) {
                        const shift = data.shift;
                        document.getElementById('activeTotalSales').textContent = 'Rs. ' + parseFloat(shift.total_sales).toFixed(2);
                        document.getElementById('activeDiscounts').textContent = 'Rs. ' + parseFloat(shift.total_discounts).toFixed(2);
                        document.getElementById('activeExpectedTotal').textContent = 'Rs. ' + parseFloat(shift.current_total).toFixed(2);
                    }
                });
        }

        // Form submissions
        document.getElementById('startShiftForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.textContent;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Starting...';

            const openingBalanceVal = document.getElementById('openingBalance').value;
            const payload = {
                opening_balance: openingBalanceVal !== '' ? parseFloat(openingBalanceVal) : null,
            };
            const adminEmail = this.querySelector('[name="admin_email"]');
            const adminPassword = this.querySelector('[name="admin_password"]');
            if (adminEmail) {
                payload.admin_email = adminEmail.value;
                payload.admin_password = adminPassword.value;
            }

            fetch('{{ route("shifts.start") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify(payload),
            })
            .then(response => response.json().then(data => ({ ok: response.ok, data })))
            .then(({ ok, data }) => {
                if (ok && data.success) {
                    closeStartShiftModal();
                    document.getElementById('startShiftForm').reset();
                    window.location.href = '{{ route("pos.index") }}';
                } else {
                    alert(data.message || 'Failed to start shift. Please try again.');
                    if (adminPassword) adminPassword.value = '';
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Failed to start shift. Please check your connection and try again.');
                submitBtn.disabled = false;
                submitBtn.textContent = originalText;
            });
        });

        document.getElementById('closeShiftForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);

            const form = this;

            fetch('{{ route("shifts.close") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify(Object.fromEntries(formData))
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Shift closed successfully!');
                    closeCloseShiftModal();
                    document.getElementById('closeShiftForm').reset();
                    window.location.reload();
                } else {
                    alert(data.message || 'Failed to close shift. Please try again.');
                    const adminPassword = form.querySelector('[name="admin_password"]');
                    if (adminPassword) adminPassword.value = '';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Failed to close shift. Please check your connection and try again.');
            });
        });

        // Auto-update active shift stats every 10 seconds
        setInterval(updateActiveShiftStats, 10000);
    </script>
</body>
</html>
