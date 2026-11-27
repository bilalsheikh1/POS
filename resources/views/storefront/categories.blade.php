@extends('layouts.storefront')

@section('title', 'Categories')
@section('meta_description', 'Browse all Snap Market product categories.')

@section('content')
    <section class="store-page-shell">
        <div class="store-page-heading">
            <p class="eyebrow">EXPLORE THE COLLECTION</p>
            <h1>Shop by category</h1>
            <p>Choose a collection to find the products you need.</p>
        </div>
        <div class="category-page-grid">
            @forelse ($categories as $category)
                <a class="category-page-card" href="{{ route('storefront.category', ['category' => $category->slug]) }}">
                    <span class="category-page-mark">{{ strtoupper(substr($category->name, 0, 1)) }}</span>
                    <span class="category-page-copy">
                        <strong>{{ $category->name }}</strong>
                        <small>{{ $category->active_products_count }} {{ Str::plural('product', $category->active_products_count) }}</small>
                    </span>
                    <span class="home-category-arrow">Browse →</span>
                </a>
            @empty
                <div class="store-empty"><h3>Categories are on the way.</h3><p>Please check back soon.</p></div>
            @endforelse
        </div>
    </section>
@endsection
