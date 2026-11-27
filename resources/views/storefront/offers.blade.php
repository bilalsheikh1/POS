@extends('layouts.storefront')

@section('title', 'Offers')
@section('meta_description', 'Find current bundle offers and pack savings at Snap Market.')

@section('content')
    <section class="store-page-shell">
        <div class="store-page-heading offers-page-heading">
            <div>
                <p class="eyebrow">GOOD DEALS</p>
                <h1>Offers & bundle savings</h1>
                <p>Save on selected packs when you shop for more.</p>
            </div>
            @if ($branches->isNotEmpty())
                <form method="POST" action="{{ route('storefront.branch') }}" class="branch-picker">
                    @csrf
                    <input type="hidden" name="page" value="offers">
                    <span>SHOPPING FROM</span>
                    <select name="branch_id" onchange="this.form.submit()">
                        @foreach ($branches as $storeBranch)
                            <option value="{{ $storeBranch->id }}" @selected($branch?->id === $storeBranch->id)>{{ $storeBranch->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>
        <div class="offers-page-list">
            @forelse ($offers as $offer)
                <article class="offer-card offer-page-card">
                    <span class="offer-badge">BUNDLE DEAL</span>
                    <div>
                        <strong>{{ $offer['product_name'] }}</strong>
                        <small>{{ $offer['variant_name'] }} · {{ $offer['unit_name'] }} pack</small>
                    </div>
                    <div class="offer-prices">
                        <strong>Rs {{ number_format($offer['sale_price'], 2) }}</strong>
                        <del>Rs {{ number_format($offer['regular_price'], 2) }}</del>
                    </div>
                    <span class="offer-saving">Save Rs {{ number_format($offer['savings'], 2) }}</span>
                    <select class="product-unit sr-only" aria-hidden="true" tabindex="-1" aria-label="{{ $offer['product_name'] }} offer pack">
                        <option value="{{ $offer['unit_id'] }}" data-factor="{{ $offer['factor'] }}" data-price="{{ $offer['sale_price'] }}" selected>{{ $offer['unit_name'] }}</option>
                    </select>
                    <button class="button button-primary add-to-cart offer-add-button" type="button" data-variant-id="{{ $offer['variant_id'] }}" data-product-name="{{ $offer['product_name'] }}" data-variant-name="{{ $offer['variant_name'] }}" data-stock="{{ $offer['stock'] }}">Add pack to cart +</button>
                </article>
            @empty
                <div class="store-empty"><h3>No special pack offers right now.</h3><p>Check back soon for upcoming deals.</p><a href="{{ route('storefront.shop') }}" class="button button-primary">Browse the shop</a></div>
            @endforelse
        </div>
    </section>
@endsection
