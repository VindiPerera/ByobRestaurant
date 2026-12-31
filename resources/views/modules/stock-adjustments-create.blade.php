@extends('layouts.app')

@section('title', 'New Stock Adjustment')

@section('content')
    <div>
        <div class="mb-8">
            <div>
                <a href="{{ route('stock.adjustments.index') }}" class="flex items-center justify-center w-9 h-9 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-600 hover:text-gray-900 transition-colors mb-2" title="Back">
                    <i class="fas fa-arrow-left text-sm"></i>
                </a>
                <h1 class="text-4xl font-bold text-gray-900">New Stock Adjustment</h1>
            </div>
            <p class="text-gray-600 mt-2">Manually increase or decrease stock quantities</p>
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-8 max-w-2xl">
            <form action="{{ route('stock.adjustments.store') }}" method="POST" class="space-y-6">
                @csrf

                <div>
                    <label for="product_id" class="block text-sm font-semibold text-gray-900 mb-2">Product <span class="text-red-600">*</span></label>
                    @php
                        $label = fn ($p) => $p->name . ' (' . ($p->is_unlimited_stock ? 'Unlimited' : 'Available: ' . $p->quantity) . ')';
                        $oldProduct = $products->firstWhere('id', old('product_id'));
                    @endphp
                    <input type="hidden" name="product_id" id="product_id" value="{{ old('product_id') }}">
                    <input type="text" id="product_search" list="product_options" autocomplete="off" required
                        placeholder="Type to search a product..." value="{{ $oldProduct ? $label($oldProduct) : '' }}"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent {{ $errors->has('product_id') ? 'border-red-600' : '' }}">
                    <datalist id="product_options">
                        @foreach($products as $product)
                            <option value="{{ $label($product) }}" data-id="{{ $product->id }}"></option>
                        @endforeach
                    </datalist>
                    @error('product_id')
                        <p class="text-red-600 text-sm mt-2">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="change_type" class="block text-sm font-semibold text-gray-900 mb-2">Change Type <span class="text-red-600">*</span></label>
                    <select name="change_type" id="change_type" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent {{ $errors->has('change_type') ? 'border-red-600' : '' }}">
                        <option value="">Select type</option>
                        <option value="increase" {{ old('change_type') === 'increase' ? 'selected' : '' }}>Increase</option>
                        <option value="decrease" {{ old('change_type') === 'decrease' ? 'selected' : '' }}>Decrease</option>
                    </select>
                    @error('change_type')
                        <p class="text-red-600 text-sm mt-2">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="quantity" class="block text-sm font-semibold text-gray-900 mb-2">Quantity <span class="text-red-600">*</span></label>
                    <input type="number" name="quantity" id="quantity" value="{{ old('quantity') }}" required min="1"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent {{ $errors->has('quantity') ? 'border-red-600' : '' }}"
                        placeholder="0">
                    @error('quantity')
                        <p class="text-red-600 text-sm mt-2">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="reason" class="block text-sm font-semibold text-gray-900 mb-2">Reason <span class="text-red-600">*</span></label>
                    <input type="text" name="reason" id="reason" value="{{ old('reason') }}" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent {{ $errors->has('reason') ? 'border-red-600' : '' }}"
                        placeholder="e.g., Stock count correction">
                    @error('reason')
                        <p class="text-red-600 text-sm mt-2">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="notes" class="block text-sm font-semibold text-gray-900 mb-2">Notes</label>
                    <textarea name="notes" id="notes" rows="3"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent"
                        placeholder="Additional notes">{{ old('notes') }}</textarea>
                    @error('notes')
                        <p class="text-red-600 text-sm mt-2">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex gap-4 pt-4">
                    <button type="submit" class="bg-red-600 hover:bg-red-700 text-white px-6 py-2 rounded-lg font-semibold transition-colors">
                        <i class="fas fa-save mr-2"></i>Save Adjustment
                    </button>
                    <a href="{{ route('stock.adjustments.index') }}" class="bg-gray-300 hover:bg-gray-400 text-gray-900 px-6 py-2 rounded-lg font-semibold transition-colors">
                        <i class="fas fa-times mr-2"></i>Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>
@endsection

@section('scripts')
<script>
    (function () {
        const search = document.getElementById('product_search');
        const hidden = document.getElementById('product_id');
        const options = Array.from(document.querySelectorAll('#product_options option'));

        function sync() {
            const match = options.find(o => o.value === search.value);
            hidden.value = match ? match.dataset.id : '';
            search.setCustomValidity(match ? '' : 'Pick a product from the list');
        }

        search.addEventListener('input', sync);
        search.addEventListener('change', sync);
        sync();
    })();
</script>
@endsection
