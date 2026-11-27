@extends('layouts.storefront')

@section('title', $selectedCategory?->name ?? 'Shop')
@section('meta_description', $selectedCategory ? 'Browse '.$selectedCategory->name.' products at Snap Market.' : 'Shop the complete Snap Market collection.')

@section('content')
    <section class="shop-page-shell">
        <div class="shop-page-heading">
            <div>
                <p class="eyebrow">THE GOOD STUFF</p>
                <h1>{{ $selectedCategory?->name ?? 'Shop the collection' }}</h1>
                <p>{{ $products->count() }} {{ Str::plural('product', $products->count()) }} available</p>
            </div>
            @if ($branches->isNotEmpty())
                <form method="POST" action="{{ route('storefront.branch') }}" class="branch-picker">
                    @csrf
                    <input type="hidden" name="page" value="{{ $selectedCategory ? 'category' : 'shop' }}">
                    @if ($selectedCategory)<input type="hidden" name="category" value="{{ $selectedCategory->slug }}">@endif
                    <span>SHOPPING FROM</span>
                    <select name="branch_id" onchange="this.form.submit()">
                        @foreach ($branches as $storeBranch)
                            <option value="{{ $storeBranch->id }}" @selected($branch?->id === $storeBranch->id)>{{ $storeBranch->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>

        @if ($selectedCategory)
            <a class="shop-clear-category" href="{{ route('storefront.shop') }}">← View all products</a>
        @endif

        @if ($products->isEmpty())
            <div class="store-empty"><h3>No products in this collection yet.</h3><p>Choose another category or check back soon.</p><a class="button button-primary" href="{{ route('storefront.categories') }}">Browse categories</a></div>
        @else
            <div class="store-product-grid">
                @foreach ($products as $product)
                    @foreach ($product->variants as $variant)
                        @php($stock = (float) ($variant->stockRecords->first()?->qty_base ?? 0))
                        @php($baseOption = $variant->unitOptions->firstWhere('unit_id', $variant->base_unit_id))
                        @php($options = $variant->unitOptions->map(fn ($option) => [
                            'id' => $option->unit_id,
                            'name' => $option->unit->short_name,
                            'factor' => (float) $option->factor_to_base,
                            'price' => (float) ($option->price ?? ((float) $variant->default_price * (float) $option->factor_to_base)),
                        ])->values())
                        <article class="store-product-card" id="product-variant-{{ $variant->id }}">
                            <div class="product-art product-art-{{ $loop->parent->index % 4 }}">
                                <span class="product-category">{{ $product->category->name }}</span>
                                <div class="product-illustration"><span>{{ strtoupper(substr($product->name, 0, 1)) }}</span></div>
                                <span class="product-number">0{{ $loop->parent->index + 1 }}</span>
                            </div>
                            <div class="store-product-info">
                                <span class="product-variant-name">{{ $variant->name }}</span>
                                <h3>{{ $product->name }}</h3>
                                <div class="product-buy-row">
                                    <label class="sr-only" for="unit-{{ $variant->id }}">Selling unit</label>
                                    <select id="unit-{{ $variant->id }}" class="product-unit">
                                        @foreach ($variant->unitOptions as $unitOption)
                                            <option value="{{ $unitOption->unit_id }}" data-factor="{{ $unitOption->factor_to_base }}" data-price="{{ $unitOption->price ?? ((float) $variant->default_price * (float) $unitOption->factor_to_base) }}">{{ $unitOption->unit->short_name }}</option>
                                        @endforeach
                                    </select>
                                    <strong>Rs {{ number_format((float) ($baseOption?->price ?? $variant->default_price), 2) }}</strong>
                                </div>
                                <button
                                    class="button button-dark add-to-cart"
                                    type="button"
                                    data-variant-id="{{ $variant->id }}"
                                    data-product-name="{{ $product->name }}"
                                    data-variant-name="{{ $variant->name }}"
                                    data-stock="{{ $stock }}"
                                    data-unit-options="{{ $options->toJson() }}"
                                    @disabled($stock <= 0)
                                >{{ $stock > 0 ? 'Add to bag  +' : 'Out of stock' }}</button>
                                @if ($stock > 0 && $stock <= 5)<small class="stock-note">Only {{ number_format($stock, 0) }} left</small>@endif
                            </div>
                        </article>
                    @endforeach
                @endforeach
            </div>
        @endif
    </section>
@endsection
