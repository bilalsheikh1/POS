@extends('layouts.storefront')

@section('title', 'Cart')
@section('meta_description', 'Review items in your Snap Market shopping cart.')

@section('content')
    <section class="store-page-shell">
        <div class="store-page-heading">
            <p class="eyebrow">YOUR ORDER</p>
            <h1>Your shopping cart</h1>
            <p>Review your items before continuing to checkout.</p>
        </div>
        <div class="cart-page-grid">
            <section class="panel cart-page-items">
                <div class="panel-heading"><div><h2>Cart items</h2><p>Update quantities or remove items here.</p></div><span class="basket-count" data-cart-count>0</span></div>
                <div class="cart-lines" data-cart-items data-empty-message="Your cart is empty. Browse the shop to find something good."><div class="basket-empty">Your cart is empty. Browse the shop to find something good.</div></div>
            </section>
            <aside class="panel cart-page-summary">
                <p class="eyebrow">ORDER SUMMARY</p>
                <h2>Subtotal</h2>
                <div class="basket-total"><span>Items total</span><strong data-cart-total>Rs 0.00</strong></div>
                <p class="summary-footnote">Delivery and payment details are confirmed at checkout.</p>
                <a class="button button-primary button-wide" href="{{ route('storefront.checkout') }}" data-cart-checkout>Continue to checkout →</a>
                <a class="button button-secondary button-wide" href="{{ route('storefront.shop') }}">Continue shopping</a>
            </aside>
        </div>
    </section>
@endsection
