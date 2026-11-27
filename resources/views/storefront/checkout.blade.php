@extends('layouts.storefront')

@section('title', 'Checkout')
@section('meta_description', 'Review your Snap Market order and enter delivery details.')

@section('content')
    <section class="checkout-shell">
        <div class="checkout-intro">
            <a href="{{ route('storefront.cart') }}" class="back-link">← Back to your cart</a>
            <p class="eyebrow">JUST A FEW DETAILS</p>
            <h1>Make it yours.</h1>
            <p>Tell us where to bring your order. Our team will confirm it with you shortly.</p>
        </div>
        <form method="POST" action="{{ route('storefront.customer') }}" data-store-outlet-form hidden>
            @csrf
            <input type="hidden" name="customer_id">
        </form>
        <div class="checkout-grid">
            <form method="POST" action="{{ route('storefront.place-order') }}" class="panel checkout-form" data-checkout-form data-cart-key="snap-online-cart" data-customer-prices="{{ $outletPrices->toJson() }}">
                @csrf
                <div class="checkout-section-heading"><span>01</span><div><h2>Your details</h2><p>We will use these to coordinate delivery.</p></div></div>
                <div class="form-grid">
                    <label class="field-full">Full name<input name="name" value="{{ old('name') }}" autocomplete="name" required placeholder="e.g. Ayesha Khan"></label>
                    <label>Phone number<input name="phone" value="{{ old('phone') }}" autocomplete="tel" required placeholder="+92 300 1234567"></label>
                    <label>Email <span class="optional">(optional)</span><input type="email" name="email" value="{{ old('email') }}" autocomplete="email" placeholder="you@example.com"></label>
                    <label class="field-full">Delivery address<input name="address" value="{{ old('address') }}" autocomplete="street-address" required placeholder="House, street, area and city"></label>
                </div>
                <div class="checkout-section-heading checkout-second"><span>02</span><div><h2>Restaurant / shop</h2><p>Every online order is assigned to the outlet account receiving the goods.</p></div></div>
                <div class="form-grid">
                    <label class="field-full">Restaurant or shop
                        <select name="customer_id" required data-store-customer>
                            @forelse ($customers as $customer)
                                <option value="{{ $customer->id }}" @selected(old('customer_id', $selectedCustomer?->id) == $customer->id)>{{ $customer->name }} · {{ ucfirst($customer->customer_type) }}</option>
                            @empty
                                <option value="">No active restaurant or shop accounts</option>
                            @endforelse
                        </select>
                    </label>
                    <label class="field-full">Fulfilment branch
                        <select name="branch_id" required>
                            @forelse ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @empty
                                <option value="">No active branches are available</option>
                            @endforelse
                        </select>
                    </label>
                    <label class="field-full">Order note <span class="optional">(optional)</span><textarea name="notes" rows="3" placeholder="Anything we should know?">{{ old('notes') }}</textarea></label>
                </div>
                <div data-cart-inputs></div>
                <button class="button button-primary button-wide checkout-submit" type="submit" data-checkout-submit>Place order <span>→</span></button>
                <p class="secure-note">Your order is reserved from available stock. The store will contact you to confirm delivery and payment.</p>
            </form>
            <aside class="panel checkout-summary">
                <div class="checkout-section-heading"><span>03</span><div><h2>Order summary</h2><p>Take one last look.</p></div></div>
                <div data-cart-items data-empty-message="Your bag is empty. Add a few favourites to continue."><div class="basket-empty">Your bag is empty. Add a few favourites to continue.</div></div>
                <div class="summary-total"><span>Subtotal</span><strong data-cart-total>Rs 0.00</strong></div>
                <p class="summary-footnote">Delivery fee, if applicable, will be confirmed by our team.</p>
            </aside>
        </div>
    </section>
@endsection
