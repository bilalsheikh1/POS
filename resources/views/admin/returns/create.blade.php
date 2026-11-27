@extends('layouts.app')

@section('title', 'Return '.$order->order_number)
@section('eyebrow', 'SALES RETURN')
@section('heading', 'Return goods')
@section('description', $order->order_number.' · '.$order->customer->name.' · '.$order->created_at->format('M j, Y'))
@section('actions')
    <a class="button button-secondary" href="{{ route('admin.returns.index', ['invoice' => $order->order_number]) }}">← Back to invoice search</a>
@endsection

@section('content')
    <div class="order-detail-grid">
        <section class="panel order-items-panel">
            <div class="panel-heading"><div><h2>Invoice items</h2><p>Select the quantity being returned.</p></div><span class="panel-tag">{{ $order->order_number }}</span></div>
            <form method="POST" action="{{ route('admin.returns.store', $order) }}" class="form-stack">
                @csrf
                <div class="order-line-list">
                    @foreach ($order->items as $item)
                        <div class="order-line">
                            <div class="order-line-symbol">{{ strtoupper(substr($item->product_name, 0, 1)) }}</div>
                            <div class="order-line-copy">
                                <strong>{{ $item->product_name }}</strong>
                                <span>{{ $item->variant_name }} · {{ $item->sku }}</span>
                                <small>Sold {{ $item->quantity }} {{ $item->unit_name }} · Previously returned {{ number_format((float) $item->quantity - $item->returnable_quantity, 3) }}</small>
                            </div>
                            <div class="order-line-qty">Rs {{ number_format((float) $item->return_unit_price, 2) }} / {{ $item->unit_name }}</div>
                            <label>Return qty
                                <input type="number" name="items[{{ $item->id }}]" min="0" max="{{ $item->returnable_quantity }}" step="0.001" value="0" @disabled($item->returnable_quantity <= 0)>
                                <small>Available: {{ number_format($item->returnable_quantity, 3) }}</small>
                            </label>
                        </div>
                    @endforeach
                </div>
                <label>Return reason<input name="reason" value="{{ old('reason') }}" maxlength="500" required placeholder="e.g. Damaged goods or incorrect items"></label>
                @if ($order->items->contains(fn ($item) => $item->returnable_quantity > 0))
                    <button class="button button-primary button-wide" type="submit">Record return and restock</button>
                @else
                    <div class="empty-state"><strong>All invoice quantities were already returned</strong><p>This invoice has no remaining returnable items.</p></div>
                @endif
            </form>
        </section>

        <aside class="panel detail-card">
            <div class="panel-heading"><div><h2>Return settlement</h2><p>How the invoice balance is handled</p></div></div>
            <div class="detail-pair"><span>Outlet</span><strong>{{ $order->customer->name }}</strong></div>
            <div class="detail-pair"><span>Invoice total</span><strong>Rs {{ number_format((float) $order->total, 2) }}</strong></div>
            <div class="detail-pair"><span>Already recovered</span><strong>Rs {{ number_format((float) $order->paid_amount, 2) }}</strong></div>
            <div class="detail-pair"><span>Balance due</span><strong>Rs {{ number_format($order->balance_due, 2) }}</strong></div>
            <div class="order-note"><span>RESTOCK & CREDIT</span><p>Returned quantities go back into this branch's stock. Return value reduces the invoice balance first; any extra is saved as outlet credit and applied to that outlet's next sale.</p></div>
        </aside>
    </div>
@endsection
