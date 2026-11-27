@extends('layouts.storefront')

@section('title', 'Home')
@section('meta_description', 'Discover everyday favourites, product categories and bundle offers at Snap Market.')

@section('content')
    <section class="store-hero" id="home">
        <div class="store-hero-copy">
            <span class="store-kicker"><span class="live-dot"></span> A LITTLE BETTER EVERYDAY</span>
            <h1>Good things,<br><em>coming your way.</em></h1>
            <p>Everyday favourites picked with care. Browse the collection and get them delivered to your door.</p>
            <div class="home-actions">
                <a class="button button-primary" href="{{ route('storefront.shop') }}">Shop all products <span>→</span></a>
                <a class="button button-secondary" href="{{ route('storefront.categories') }}">Browse categories</a>
            </div>
        </div>
        <div class="hero-art" aria-hidden="true">
            <div class="hero-sun"></div><div class="hero-orbit orbit-one"></div><div class="hero-orbit orbit-two"></div>
            <div class="hero-sticker sticker-top">MADE FOR<br>YOUR EVERYDAY</div><div class="hero-sticker sticker-bottom">FRESH PICKS<br>JUST FOR YOU</div>
            <div class="hero-product-shape"><span></span></div>
            <div class="hero-leaf leaf-one"></div><div class="hero-leaf leaf-two"></div>
        </div>
    </section>

    <section class="home-content">
        <div class="home-section-heading">
            <div><p class="eyebrow">FIND YOUR FAVOURITES</p><h2>Shop by category</h2></div>
            <a href="{{ route('storefront.categories') }}">All categories →</a>
        </div>
        <div class="home-category-grid">
            @forelse ($categories as $category)
                <a class="home-category-card" href="{{ route('storefront.category', ['category' => $category->slug]) }}">
                    <span class="home-category-mark">{{ strtoupper(substr($category->name, 0, 1)) }}</span>
                    <span><strong>{{ $category->name }}</strong><small>{{ $category->active_products_count }} {{ Str::plural('product', $category->active_products_count) }}</small></span>
                    <span class="home-category-arrow">→</span>
                </a>
            @empty
                <p class="offers-empty">Our first categories are coming soon.</p>
            @endforelse
        </div>
        <a class="home-offers-banner" href="{{ route('storefront.offers') }}">
            <span><strong>Good things come in bundles.</strong><small>Explore our offers and save on selected packs.</small></span>
            <span>See offers →</span>
        </a>
    </section>
@endsection
