@extends('layouts.app')

@section('title', 'Restaurants & shops')
@section('eyebrow', 'WHOLESALE ACCOUNTS')
@section('heading', 'Restaurants & shops')
@section('description', 'Create outlet accounts, set their own product rates and give each outlet a credit limit.')

@section('content')
    <div class="catalog-admin-grid management-page">
        <section class="panel product-create-panel">
            <div class="panel-heading"><div><h2>Add an outlet</h2><p>Restaurant and shop accounts share stock and sales reporting.</p></div><span class="panel-tag">NEW ACCOUNT</span></div>
            <form method="POST" action="{{ route('admin.customers.store') }}" class="form-stack">
                @csrf
                <label>Restaurant / shop name<input name="name" value="{{ old('name') }}" required maxlength="120" placeholder="e.g. Green Table Restaurant"></label>
                <label>Account type<select name="customer_type" required><option value="restaurant" @selected(old('customer_type') === 'restaurant')>Restaurant</option><option value="shop" @selected(old('customer_type') === 'shop')>Shop</option></select></label>
                <label>Phone<input name="phone" value="{{ old('phone') }}" maxlength="40" placeholder="+92 300 1234567"></label>
                <label>Email <span class="optional">(optional)</span><input type="email" name="email" value="{{ old('email') }}" maxlength="255" placeholder="orders@example.com"></label>
                <label>Address <span class="optional">(optional)</span><input name="address" value="{{ old('address') }}" maxlength="255" placeholder="Area, city"></label>
                <label>Credit limit (Rs)<input name="credit_limit" type="number" step="0.01" min="0" value="{{ old('credit_limit', '0') }}" required><small>Set to 0 to disable credit for this outlet.</small></label>
                <button class="button button-primary button-wide" type="submit">Add outlet account</button>
            </form>
        </section>

        <section class="outlet-list">
            <div class="panel-heading outlet-list-heading"><div><h2>Outlet accounts</h2><p>{{ $customers->count() }} restaurants and shops</p></div><span class="panel-tag">ACCOUNTS</span></div>
            @forelse ($customers as $customer)
                @php($creditSales = (float) ($customer->credit_sales_total ?? 0))
                @php($creditPaid = (float) ($customer->credit_paid_total ?? 0))
                @php($creditReturned = (float) ($customer->credit_returned_total ?? 0))
                <article class="panel outlet-card">
                    <div class="outlet-card-head">
                        <div class="outlet-initial">{{ strtoupper(substr($customer->name, 0, 1)) }}</div>
                        <div class="outlet-card-title"><strong>{{ $customer->name }}</strong><span>{{ ucfirst($customer->customer_type) }} · {{ $customer->phone ?? 'No phone' }}</span></div>
                        <span class="status-pill {{ $customer->is_active ? 'status-completed' : 'status-cancelled' }}">{{ $customer->is_active ? 'Active' : 'Inactive' }}</span>
                    </div>
                    <div class="outlet-stats">
                        <div><span>CREDIT LIMIT</span><strong>Rs {{ number_format((float) $customer->credit_limit, 2) }}</strong></div>
                        <div><span>OUTSTANDING</span><strong class="{{ $creditSales - $creditPaid - $creditReturned > 0 ? 'stock-low' : '' }}">Rs {{ number_format(max(0, $creditSales - $creditPaid - $creditReturned), 2) }}</strong></div>
                        <div><span>OUTLET CREDIT</span><strong>Rs {{ number_format((float) $customer->credit_balance, 2) }}</strong></div>
                        <div><span>ASSIGNED STAFF</span><strong>{{ $customer->staff->pluck('name')->join(', ') ?: 'No staff assigned' }}</strong></div>
                    </div>
                    @if ($customer->address || $customer->email)<p class="outlet-contact">{{ $customer->address }}{{ $customer->address && $customer->email ? ' · ' : '' }}{{ $customer->email }}</p>@endif

                    <div class="outlet-actions">
                        <details class="outlet-details management-edit">
                            <summary class="button button-secondary">Edit outlet details</summary>
                            <form method="POST" action="{{ route('admin.customers.update', $customer) }}" class="management-edit-form">
                                @csrf
                                @method('PUT')
                                <div class="form-grid">
                                    <label>Name<input name="name" value="{{ $customer->name }}" required maxlength="120"></label>
                                    <label>Type<select name="customer_type"><option value="restaurant" @selected($customer->customer_type === 'restaurant')>Restaurant</option><option value="shop" @selected($customer->customer_type === 'shop')>Shop</option></select></label>
                                    <label>Phone<input name="phone" value="{{ $customer->phone }}" maxlength="40"></label>
                                    <label>Email<input type="email" name="email" value="{{ $customer->email }}" maxlength="255"></label>
                                    <label>Address<input name="address" value="{{ $customer->address }}" maxlength="255"></label>
                                    <label>Credit limit (Rs)<input name="credit_limit" type="number" step="0.01" min="0" value="{{ $customer->credit_limit }}" required></label>
                                    <label>Status<select name="is_active"><option value="1" @selected($customer->is_active)>Active</option><option value="0" @selected(! $customer->is_active)>Inactive</option></select></label>
                                </div>
                                <button class="button button-primary" type="submit">Save outlet</button>
                            </form>
                        </details>
                        <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}" data-confirm="{{ 'Delete the outlet account for '.$customer->name.'? Any saved outlet-specific prices will also be removed. Accounts with sales, credit history, or assigned staff cannot be deleted.' }}">
                            @csrf
                            @method('DELETE')
                            <button class="button button-danger" type="submit">Delete outlet</button>
                        </form>
                    </div>

                    <details class="outlet-details">
                        <summary>Outlet-specific product rates ({{ $customer->prices->count() }})</summary>
                        <div class="outlet-price-list">
                            @forelse ($customer->prices as $price)
                                <div class="outlet-price-row">
                                    <span>{{ $price->variant->product->name }} · {{ $price->variant->name }} / {{ $price->unit->short_name }}</span>
                                    <strong>Rs {{ number_format((float) $price->rate, 2) }}</strong>
                                    <form method="POST" action="{{ route('admin.customers.prices.destroy', [$customer, $price]) }}" data-confirm="{{ 'Remove the special price for '.$price->variant->product->name.'?' }}">@csrf @method('DELETE')<button class="price-remove" type="submit" aria-label="Remove outlet price">×</button></form>
                                </div>
                            @empty
                                <p class="outlet-empty">No special rates set. This outlet currently uses the product's standard price.</p>
                            @endforelse
                        </div>
                        @if ($variants->isNotEmpty())
                            <form method="POST" action="{{ route('admin.customers.prices.store', $customer) }}" class="outlet-price-form" data-customer-price-form>
                                @csrf
                                <label>Product / selling unit
                                    <select name="unit_id" required data-customer-price-unit>
                                        @foreach ($variants as $variant)
                                            @foreach ($variant->unitOptions as $unitOption)
                                                <option value="{{ $unitOption->unit_id }}" data-variant-id="{{ $variant->id }}">{{ $variant->product->name }} · {{ $variant->name }} / {{ $unitOption->unit->short_name }}</option>
                                            @endforeach
                                        @endforeach
                                    </select>
                                </label>
                                <input type="hidden" name="variant_id" value="{{ $variants->first()->id }}" data-customer-price-variant>
                                <label>Outlet sale rate (Rs)<input name="rate" type="number" step="0.01" min="0" required placeholder="e.g. 110.00"></label>
                                <button class="button button-primary" type="submit">Save rate</button>
                            </form>
                        @else
                            <p class="outlet-empty">Add products before setting outlet-specific rates.</p>
                        @endif
                    </details>
                </article>
            @empty
                <div class="panel empty-state"><strong>No restaurant or shop accounts yet</strong><p>Add an outlet to assign sales staff and configure custom prices.</p></div>
            @endforelse
        </section>
    </div>
@endsection
