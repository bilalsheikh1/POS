<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('meta_description', 'Shop everyday favourites at Snap Market.')">
    <link rel="canonical" href="{{ url()->current() }}">
    <title>@yield('title', 'Shop') · Snap Market</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="store-body">
    <header class="store-header">
        <a href="{{ route('storefront.index') }}" class="store-brand"><span class="brand-mark">S</span><span>snap<span class="brand-light">market</span></span></a>
        <nav aria-label="Main navigation">
            <a href="{{ route('storefront.index') }}" @class(['current' => request()->routeIs('storefront.index')])>Home</a>
            <a href="{{ route('storefront.shop') }}" @class(['current' => request()->routeIs('storefront.shop')])>Shop</a>
            <div class="store-nav-category">
                <a href="{{ route('storefront.categories') }}" @class(['current' => request()->routeIs('storefront.categories') || request()->routeIs('storefront.category')])>Categories</a>
                <details class="store-nav-dropdown">
                    <summary aria-label="Browse categories"></summary>
                    <div class="store-nav-menu">
                        <a href="{{ route('storefront.categories') }}">All categories</a>
                        @foreach ($categories as $category)
                            <a href="{{ route('storefront.category', ['category' => $category->slug]) }}">
                                {{ $category->name }} <span>{{ $category->active_products_count }}</span>
                            </a>
                        @endforeach
                    </div>
                </details>
            </div>
            <a href="{{ route('storefront.offers') }}" @class(['current' => request()->routeIs('storefront.offers')])>Offers</a>
            <a href="{{ route('storefront.cart') }}" class="store-bag-link" @class(['current' => request()->routeIs('storefront.cart')])>Cart <span data-cart-count>0</span></a>
            <a href="{{ route('login') }}" class="staff-link">Staff portal</a>
        </nav>
    </header>
    @if (session('success'))
        <div class="store-notice">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="store-notice error"><strong>We couldn't place that order.</strong> {{ $errors->first() }}</div>
    @endif
    <main>@yield('content')</main>
    <footer class="store-footer"><span>snap.market</span><span>Thoughtful essentials, delivered simply.</span></footer>
</body>
</html>
