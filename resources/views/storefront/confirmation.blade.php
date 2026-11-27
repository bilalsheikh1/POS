@extends('layouts.storefront')

@section('title', 'Order received')
@section('meta_description', 'Your Snap Market online order has been received.')

@section('content')
    <section class="confirmation-shell" data-order-confirmation>
        <div class="confirmation-check">✓</div>
        <p class="eyebrow">ORDER RECEIVED</p>
        <h1>That's a good choice.</h1>
        <p class="confirmation-copy">Thanks, {{ $order->contact_name }}. Your order has been assigned to {{ $order->customer->name }} and sent to {{ $order->branch->name }}. It is waiting for admin approval; the store will contact you after review to confirm delivery and payment.</p>
        <div class="confirmation-number"><span>ORDER NUMBER</span><strong>{{ $order->order_number }}</strong><span class="status-pill status-{{ $order->status }}">{{ ucfirst($order->status) }}</span></div>
        <div class="status-pill status-{{ $order->approval_status }}">Approval: {{ ucfirst($order->approval_status) }}</div>
        <div class="panel confirmation-summary">
            @foreach ($order->items as $item)
                <div class="summary-line"><span>{{ $item->quantity }} × {{ $item->product_name }} <small>{{ $item->variant_name }}</small></span><strong>Rs {{ number_format((float) $item->line_total, 2) }}</strong></div>
            @endforeach
            <div class="summary-line summary-total"><span>Total</span><strong>Rs {{ number_format((float) $order->total, 2) }}</strong></div>
        </div>
        <a href="{{ route('storefront.shop') }}" class="button button-primary">Keep browsing</a>
    </section>
@endsection
