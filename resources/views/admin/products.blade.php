@extends('layouts.app')

@section('title', 'Products')
@section('eyebrow', 'YOUR CATALOG')
@section('heading', 'Products')
@section('description', 'Manage what you sell, its pricing and starting inventory.')

@section('content')
    <div class="catalog-admin-grid management-page">
        <section class="panel product-create-panel">
            <div class="panel-heading"><div><h2>Add a product</h2><p>Create a product, variant and opening stock.</p></div><span class="panel-tag">NEW ITEM</span></div>
            @if ($categories->isEmpty() || $units->isEmpty() || $branches->isEmpty())
                <div class="notice notice-error">Add an active branch, category and unit before creating products.</div>
            @else
                <form method="POST" action="{{ route('admin.products.store') }}" class="form-stack">
                    @csrf
                    <label>Product name<input name="name" value="{{ old('name') }}" required maxlength="160" placeholder="e.g. Citrus Sparkling Water"></label>
                    <label>Category<select name="category_id" required>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>@endforeach</select></label>
                    <label>Variant name<input name="variant_name" value="{{ old('variant_name') }}" required maxlength="120" placeholder="e.g. 330 ml can"></label>
                    <label>SKU<input name="sku" value="{{ old('sku') }}" required maxlength="80" placeholder="e.g. DRK-002"></label>
                    <label>Measurement / note <span class="optional">(optional)</span><input name="measurement_title" value="{{ old('measurement_title') }}" maxlength="80" placeholder="e.g. Pack of 6"></label>
                    <label>Base unit<select name="base_unit_id" required>@foreach ($units as $unit)<option value="{{ $unit->id }}" @selected(old('base_unit_id') == $unit->id)>{{ $unit->name }} ({{ $unit->short_name }})</option>@endforeach</select></label>
                    <div class="form-grid">
                        <label>Selling price<input name="default_price" type="number" step="0.01" min="0" value="{{ old('default_price', '0.00') }}" required></label>
                        <label>Cost price<input name="cost_price" type="number" step="0.01" min="0" value="{{ old('cost_price', '0.00') }}" required></label>
                    </div>
                    <label>Stock branch<select name="branch_id" required>@foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach</select></label>
                    <label>Opening stock<input name="opening_stock" type="number" step="0.001" min="0" value="{{ old('opening_stock', '0') }}" required><small>Counted in the selected base unit.</small></label>
                    <button class="button button-primary button-wide" type="submit">Save product</button>
                </form>
            @endif
        </section>

        <section class="panel product-list-panel">
            <div class="panel-heading"><div><h2>Product catalog</h2><p>{{ $products->count() }} {{ Str::plural('product', $products->count()) }} in your catalog</p></div><span class="panel-tag">LIVE</span></div>
            @if ($products->isEmpty())
                <div class="empty-state"><strong>No products yet</strong><p>Add your first product using the form.</p></div>
            @else
                <div class="product-list">
                    @foreach ($products as $product)
                        <article class="catalog-product management-card">
                            <span class="catalog-product-icon">{{ strtoupper(substr($product->name, 0, 1)) }}</span>
                            <div class="catalog-product-main">
                                <div class="management-card-heading">
                                    <div>
                                        <strong>{{ $product->name }}</strong>
                                        <small>{{ $product->category->name }} @if($product->measurement_title)· {{ $product->measurement_title }}@endif</small>
                                    </div>
                                    <span class="status-pill {{ $product->is_active ? 'status-completed' : 'status-cancelled' }}">{{ $product->is_active ? 'Active' : 'Inactive' }}</span>
                                </div>

                                <div class="management-actions">
                                    <details class="management-edit">
                                        <summary class="button button-secondary">Edit product</summary>
                                        <form method="POST" action="{{ route('admin.products.update', $product) }}" class="management-edit-form">
                                            @csrf
                                            @method('PUT')
                                            <div class="form-grid">
                                                <label>Product name<input name="name" value="{{ $product->name }}" required maxlength="160"></label>
                                                <label>Category<select name="category_id" required>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected($product->category_id === $category->id)>{{ $category->name }}</option>@endforeach</select></label>
                                                <label>Measurement / note<input name="measurement_title" value="{{ $product->measurement_title }}" maxlength="80"></label>
                                                <label>Status<select name="is_active" required><option value="1" @selected($product->is_active)>Active</option><option value="0" @selected(! $product->is_active)>Inactive</option></select></label>
                                            </div>
                                            <button class="button button-primary" type="submit">Save product</button>
                                        </form>
                                    </details>
                                    <form method="POST" action="{{ route('admin.products.destroy', $product) }}" data-confirm="{{ 'Delete '.$product->name.'? Its outlet-specific prices and stock entries will also be removed. Products with transaction history cannot be deleted.' }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="button button-danger" type="submit">Delete</button>
                                    </form>
                                </div>

                                @foreach ($product->variants as $variant)
                                    <div class="catalog-variant management-variant">
                                        <span>{{ $variant->name }} <small>({{ $variant->sku }})</small></span>
                                        <span>Cost Rs {{ number_format((float) $variant->cost_price, 2) }} · Retail Rs {{ number_format((float) $variant->default_price, 2) }} / {{ $variant->baseUnit->short_name }}</span>
                                        <details class="management-edit">
                                            <summary class="button button-secondary">Edit variant</summary>
                                            <form method="POST" action="{{ route('admin.products.variants.update', [$product, $variant]) }}" class="management-edit-form">
                                                @csrf
                                                @method('PUT')
                                                <div class="form-grid">
                                                    <label>Variant name<input name="name" value="{{ $variant->name }}" required maxlength="120"></label>
                                                    <label>SKU<input name="sku" value="{{ $variant->sku }}" required maxlength="80"></label>
                                                    <label>Selling price<input name="default_price" type="number" step="0.01" min="0" value="{{ $variant->default_price }}" required></label>
                                                    <label>Cost price<input name="cost_price" type="number" step="0.01" min="0" value="{{ $variant->cost_price }}" required></label>
                                                </div>
                                                <button class="button button-primary" type="submit">Save variant</button>
                                            </form>
                                        </details>
                                    </div>
                                    @foreach ($variant->stockRecords as $stock)
                                        <div class="catalog-stock"><span>{{ $stock->branch->name }}</span><strong class="{{ (float) $stock->qty_base <= 5 ? 'stock-low' : '' }}">{{ number_format((float) $stock->qty_base, 3) }} {{ $variant->baseUnit->short_name }}</strong></div>
                                    @endforeach
                                @endforeach
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endsection
