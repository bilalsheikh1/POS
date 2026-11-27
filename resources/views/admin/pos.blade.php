@extends('layouts.app')

@section('title', 'Point of sale')
@section('eyebrow', 'IN-STORE CHECKOUT')
@section('heading', 'Point of sale')
@section('description', 'Build a basket, take payment and keep stock up to date.')
@section('actions')
    <form method="GET" action="{{ route('admin.pos.index') }}" class="inline-branch-select">
        <span>SELLING FROM</span>
        <select name="branch_id" onchange="this.form.submit()">
            @foreach ($branches as $storeBranch)<option value="{{ $storeBranch->id }}" @selected($branch->id === $storeBranch->id)>{{ $storeBranch->name }}</option>@endforeach
        </select>
        <span>OUTLET</span>
        <select name="customer_id" onchange="this.form.submit()" @disabled($customers->isEmpty())>
            @forelse ($customers as $customer)
                <option value="{{ $customer->id }}" @selected($selectedCustomer?->id === $customer->id)>{{ $customer->name }}</option>
            @empty
                <option value="">Add an outlet first</option>
            @endforelse
        </select>
    </form>
@endsection

@section('content')
    @if (! auth()->user()->isAdmin())
        <div class="notice notice-success">Your sale will remain pending until an administrator approves it. Stock is reserved while it is under review.</div>
    @endif
    <div class="pos-layout" data-pos-root>
        <section class="pos-products-panel">
            <div class="pos-search-row">
                <label class="search-box"><span>⌕</span><input type="search" placeholder="Search products or SKU..." data-product-search></label>
                <div class="category-filters" data-category-filters>
                    <button class="filter-chip active" type="button" data-category-filter="all">All products</button>
                    @foreach ($categories as $category)
                        <button class="filter-chip" type="button" data-category-filter="{{ $category->id }}">{{ $category->name }}</button>
                    @endforeach
                </div>
            </div>
            <div class="pos-product-grid">
                @foreach ($products as $product)
                    @foreach ($product->variants as $variant)
                        @php($stock = (float) ($variant->stockRecords->first()?->qty_base ?? 0))
                        @php($baseOption = $variant->unitOptions->firstWhere('unit_id', $variant->base_unit_id))
                        @php($baseCustomerPrice = $variant->customerPrices->firstWhere('unit_id', $variant->base_unit_id)?->rate)
                        @php($options = $variant->unitOptions->map(fn ($option) => [
                            'id' => $option->unit_id,
                            'name' => $option->unit->short_name,
                            'factor' => (float) $option->factor_to_base,
                            'price' => (float) ($variant->customerPrices->firstWhere('unit_id', $option->unit_id)?->rate ?? $option->price ?? ((float) $variant->default_price * (float) $option->factor_to_base)),
                        ])->values())
                        <article class="pos-product-card {{ $stock <= 0 ? 'is-out' : '' }}" data-product-card data-category="{{ $product->category_id }}" data-search="{{ strtolower($product->name.' '.$variant->name.' '.$variant->sku) }}">
                            <div class="pos-product-symbol">{{ strtoupper(substr($product->name, 0, 1)) }}</div>
                            <div class="pos-product-details"><span>{{ $product->category->name }} · {{ $variant->sku }}</span><strong>{{ $product->name }}</strong><small>{{ $variant->name }}</small><span class="pos-customer-rate">Rs {{ number_format((float) ($baseCustomerPrice ?? $baseOption?->price ?? $variant->default_price), 2) }} / unit</span></div>
                            <div class="pos-product-bottom">
                                <span class="stock-inline {{ $stock <= 5 ? 'stock-low' : '' }}">{{ number_format($stock, 3) }} {{ $variant->baseUnit->short_name }}</span>
                                <label class="sr-only" for="pos-unit-{{ $variant->id }}">Selling unit</label>
                                <select id="pos-unit-{{ $variant->id }}" class="product-unit">
                                    @foreach ($variant->unitOptions as $unitOption)
                                        @php($customerRate = $variant->customerPrices->firstWhere('unit_id', $unitOption->unit_id)?->rate)
                                        <option value="{{ $unitOption->unit_id }}" data-factor="{{ $unitOption->factor_to_base }}" data-price="{{ $customerRate ?? $unitOption->price ?? ((float) $variant->default_price * (float) $unitOption->factor_to_base) }}">{{ $unitOption->unit->short_name }}</option>
                                    @endforeach
                                </select>
                                <button
                                    class="pos-add-button add-to-cart"
                                    type="button"
                                    data-variant-id="{{ $variant->id }}"
                                    data-product-name="{{ $product->name }}"
                                    data-variant-name="{{ $variant->name }}"
                                    data-sku="{{ $variant->sku }}"
                                    data-stock="{{ $stock }}"
                                    data-unit-options="{{ $options->toJson() }}"
                                    @disabled($stock <= 0)
                                >+</button>
                            </div>
                        </article>
                    @endforeach
                @endforeach
            </div>
            <div class="empty-state pos-empty" data-no-products hidden><strong>No products found</strong><p>Try a different search or category.</p></div>
        </section>

        <aside class="panel pos-cart-panel">
            <div class="cart-title"><div><p class="eyebrow">CURRENT SALE</p><h2>Basket</h2></div><span class="basket-count" data-cart-count>0</span></div>
            <div class="cart-lines" data-cart-items><div class="basket-empty">Your basket is empty.<br>Add products to start a sale.</div></div>
            <form method="POST" action="{{ route('admin.pos.store') }}" class="pos-checkout-form" data-checkout-form data-cart-key="snap-pos-cart-{{ $selectedCustomer?->id ?? 'no-outlet' }}" data-credit-balance="{{ $selectedCustomer?->credit_balance ?? 0 }}">
                @csrf
                <input type="hidden" name="branch_id" value="{{ $branch->id }}">
                @if ($selectedCustomer)
                    <input type="hidden" name="customer_id" value="{{ $selectedCustomer->id }}">
                    <div class="pos-outlet-account"><span>RESTAURANT / SHOP</span><strong>{{ $selectedCustomer->name }}</strong><small>Credit limit Rs {{ number_format((float) $selectedCustomer->credit_limit, 2) }} · Outlet credit Rs {{ number_format((float) $selectedCustomer->credit_balance, 2) }} applies automatically</small></div>
                @else
                    <div class="notice notice-error staff-notice">Add a restaurant or shop account before making a sale.</div>
                @endif
                <div data-cart-inputs></div>
                <div class="pos-form-row">
                    <label>Discount (Rs)<input name="discount" type="number" step="0.01" min="0" value="0" data-cart-discount></label>
                    <label>Payment<select name="payment_method"><option value="cash">Cash</option><option value="card">Card</option><option value="bank_transfer">Bank transfer</option>@if($selectedCustomer)<option value="credit">Credit to outlet</option>@endif</select></label>
                </div>
                <div class="pos-total-row"><span>Due now</span><strong data-cart-total>Rs 0.00</strong></div>
                <button class="button button-primary button-wide" type="submit" data-checkout-submit @disabled(! $selectedCustomer)>{{ auth()->user()->isAdmin() ? 'Complete sale' : 'Submit for approval' }} <span>→</span></button>
                <p class="pos-helper">Stock updates on sale. Credit orders are added to this outlet's outstanding balance.</p>
            </form>
        </aside>
    </div>
@endsection
