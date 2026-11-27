@extends('layouts.app')

@section('title', $order->order_number)
@section('eyebrow', 'ORDER DETAILS')
@section('heading', $order->order_number)
@section('description')
    Placed {{ $order->created_at->format('F j, Y \a\t g:i a') }} · {{ $order->source === 'pos' ? 'In-store sale' : 'Online order' }}
@endsection
@section('actions')
    <a class="button button-secondary" href="{{ route('admin.orders.index') }}">← All orders</a>
    <button class="button button-secondary" type="button" onclick="window.print()">Print</button>
@endsection

@section('content')
    <div class="order-detail-grid">
        <section class="panel order-items-panel">
            <div class="panel-heading"><div><h2>Items ordered</h2><p>{{ $order->items->count() }} line items</p></div><span class="status-pill status-{{ $order->status }}">{{ ucfirst($order->status) }}</span></div>
            <div class="order-line-list">
                @foreach ($order->items as $item)
                    <div class="order-line">
                        <div class="order-line-symbol">{{ strtoupper(substr($item->product_name, 0, 1)) }}</div>
                        <div class="order-line-copy"><strong>{{ $item->product_name }}</strong><span>{{ $item->variant_name }} · {{ $item->sku }}</span></div>
                        <div class="order-line-qty">{{ $item->quantity }} {{ $item->unit_name }} × Rs {{ number_format((float) $item->unit_price, 2) }}<small>{{ number_format((float) $item->salesReturnItems->sum('quantity'), 3) }} returned</small></div>
                        <strong>Rs {{ number_format((float) $item->line_total, 2) }}</strong>
                    </div>
                @endforeach
            </div>
            <div class="order-totals">
                <div><span>Subtotal</span><span>Rs {{ number_format((float) $order->subtotal, 2) }}</span></div>
                <div><span>Discount</span><span>− Rs {{ number_format((float) $order->discount, 2) }}</span></div>
                <div><span>Tax</span><span>Rs {{ number_format((float) $order->tax, 2) }}</span></div>
                <div class="grand-total"><strong>Total</strong><strong>Rs {{ number_format((float) $order->total, 2) }}</strong></div>
                <div><span>Recovered</span><span>Rs {{ number_format((float) $order->paid_amount, 2) }}</span></div>
                <div><span>Returned value</span><span>Rs {{ number_format((float) $order->returned_amount, 2) }}</span></div>
                <div class="{{ $order->balance_due > 0 ? 'stock-low' : '' }}"><strong>Balance due</strong><strong>Rs {{ number_format($order->balance_due, 2) }}</strong></div>
            </div>
        </section>
        <aside class="order-side-column">
            <section class="panel detail-card">
                <div class="panel-heading"><div><h2>Order approval</h2><p>Admin review before fulfilment</p></div><span class="status-pill status-{{ $order->approval_status }}">{{ ucfirst($order->approval_status) }}</span></div>
                @if ($order->approval_comment)
                    <div class="order-note"><span>{{ $order->approval_status === 'rejected' ? 'REJECTION REASON' : 'ADMIN COMMENT' }}</span><p>{{ $order->approval_comment }}</p></div>
                @endif
                @if ($order->approval_status === 'pending')
                    @if (auth()->user()->isAdmin())
                        <form method="POST" action="{{ route('admin.orders.approval', $order) }}" class="form-stack">
                            @csrf
                            <label>Comment <span class="optional">(optional for approval; required for rejection)</span><textarea name="approval_comment" rows="3" maxlength="1000" placeholder="Add approval notes or explain why this order is rejected">{{ old('approval_comment') }}</textarea></label>
                            <small>Rejecting returns reserved stock. Any payment already collected is issued as outlet credit.</small>
                            <div class="approval-review-buttons">
                                @if ($order->status !== 'cancelled')
                                    <button class="button button-primary" type="submit" name="decision" value="approve">Approve order</button>
                                @endif
                                <button class="button button-danger" type="submit" name="decision" value="reject">Reject order</button>
                            </div>
                        </form>
                    @else
                        <p class="approval-pending-note">This order is waiting for admin approval. Returns and credit recovery are unavailable until it is approved.</p>
                    @endif
                @elseif ($order->approval_status === 'rejected')
                    <p class="approval-pending-note">This order was rejected by an administrator. Stock has been restored and the reason is shown above.</p>
                @elseif ($order->reviewedBy)
                    <div class="detail-pair"><span>Reviewed by</span><strong>{{ $order->reviewedBy->name }}</strong></div>
                @elseif ($order->createdBy?->isAdmin())
                    <p class="approval-pending-note">This order was created by an administrator and did not need approval.</p>
                @endif
            </section>
            <section class="panel detail-card">
                <div class="panel-heading"><div><h2>Customer</h2><p>Contact details</p></div></div>
                <strong>{{ $order->source === 'online' ? $order->contact_name : $order->customer?->name }}</strong>
                <p>{{ $order->source === 'online' ? $order->contact_phone : $order->customer?->phone }}</p>
                @if ($order->source === 'online' && $order->contact_email)<p>{{ $order->contact_email }}</p>@elseif ($order->customer?->email)<p>{{ $order->customer->email }}</p>@endif
                @if ($order->source === 'online' && $order->delivery_address)<p>{{ $order->delivery_address }}</p>@elseif ($order->customer?->address)<p>{{ $order->customer->address }}</p>@endif
                <div class="detail-pair"><span>Restaurant / shop</span><strong>{{ $order->customer?->name ?? '—' }}</strong></div>
                @if ($order->notes)<div class="order-note"><span>NOTE</span><p>{{ $order->notes }}</p></div>@endif
            </section>
            <section class="panel detail-card">
                <div class="panel-heading"><div><h2>Fulfilment</h2><p>Branch and payment</p></div></div>
                <div class="detail-pair"><span>Branch</span><strong>{{ $order->branch->name }}</strong></div>
                <div class="detail-pair"><span>Payment</span><strong>{{ ucfirst(str_replace('_', ' ', $order->payment_method ?? 'not set')) }}</strong></div>
                <div class="detail-pair"><span>Payment status</span><span class="status-pill status-{{ $order->payment_status }}">{{ ucfirst($order->payment_status) }}</span></div>
                @if ($order->payment_method === 'credit')<div class="detail-pair"><span>Credit limit</span><strong>Rs {{ number_format((float) $order->customer?->credit_limit, 2) }}</strong></div>@endif
                @if ($order->createdBy)<div class="detail-pair"><span>Processed by</span><strong>{{ $order->createdBy->name }}</strong></div>@endif
            </section>
            @if ($order->payments->isNotEmpty())
                <section class="panel detail-card">
                    <div class="panel-heading"><div><h2>Payment history</h2><p>Payments received against this invoice</p></div></div>
                    <div class="payment-history">
                        @foreach ($order->payments as $payment)
                            <div class="payment-history-row">
                                <span><strong>Rs {{ number_format((float) $payment->amount, 2) }}</strong><small>{{ $payment->received_at->format('M j, Y · g:i a') }} · {{ ucfirst(str_replace('_', ' ', $payment->method)) }}</small></span>
                                <span>{{ $payment->receivedBy?->name ?? 'System' }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
            @if ($order->salesReturns->isNotEmpty())
                <section class="panel detail-card">
                    <div class="panel-heading"><div><h2>Return history</h2><p>Stock and outlet balance adjustments</p></div></div>
                    <div class="payment-history">
                        @foreach ($order->salesReturns as $salesReturn)
                            <div class="payment-history-row">
                                <span><strong>{{ $salesReturn->return_number }} · Rs {{ number_format((float) $salesReturn->total_amount, 2) }}</strong><small>{{ $salesReturn->created_at->format('M j, Y · g:i a') }} · {{ $salesReturn->reason }}</small></span>
                                <span>Outlet credit Rs {{ number_format((float) $salesReturn->customer_credit_amount, 2) }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
            @if ($order->creditTransactions->isNotEmpty())
                <section class="panel detail-card">
                    <div class="panel-heading"><div><h2>Outlet credit adjustments</h2><p>Credit issued or applied on this invoice</p></div></div>
                    <div class="payment-history">
                        @foreach ($order->creditTransactions as $creditTransaction)
                            <div class="payment-history-row">
                                <span><strong>{{ ucfirst($creditTransaction->type) }} · Rs {{ number_format((float) $creditTransaction->amount, 2) }}</strong><small>{{ $creditTransaction->created_at->format('M j, Y · g:i a') }} · {{ $creditTransaction->notes }}</small></span>
                                <span>{{ $creditTransaction->createdBy?->name ?? 'System' }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
            @if ($order->approval_status === 'approved' && $order->status !== 'cancelled' && in_array($order->customer?->customer_type, ['restaurant', 'shop'], true))
                <section class="panel detail-card">
                    <div class="panel-heading"><div><h2>Sales returns</h2><p>Record items returned against this invoice.</p></div></div>
                    <a class="button button-secondary button-wide" href="{{ route('admin.returns.create', $order) }}">Process return</a>
                </section>
            @endif
            @if ($order->approval_status === 'approved' && $order->payment_method === 'credit' && $order->balance_due > 0 && $order->status !== 'cancelled')
                <section class="panel detail-card">
                    <div class="panel-heading"><div><h2>Recover payment</h2><p>Remaining Rs {{ number_format($order->balance_due, 2) }}</p></div></div>
                    <form method="POST" action="{{ route('admin.receivables.payments.store', $order) }}" class="form-stack">
                        @csrf
                        <label>Amount (Rs)<input name="amount" type="number" step="0.01" min="0.01" max="{{ number_format($order->balance_due, 2, '.', '') }}" required></label>
                        <label>Payment method<select name="method"><option value="cash">Cash</option><option value="card">Card</option><option value="bank_transfer">Bank transfer</option></select></label>
                        <label>Reference <span class="optional">(optional)</span><input name="reference" maxlength="120"></label>
                        <button class="button button-primary button-wide" type="submit">Save recovery</button>
                    </form>
                </section>
            @endif
            @if ($order->approval_status === 'approved' && $order->source === 'online' && in_array($order->status, ['pending', 'processing'], true))
                <section class="panel detail-card">
                    <div class="panel-heading"><div><h2>Update order</h2><p>Changes apply to this online order.</p></div></div>
                    <form method="POST" action="{{ route('admin.orders.status', $order) }}" class="form-stack">
                        @csrf
                        <label>Status
                            <select name="status">
                                @if ($order->status === 'pending')<option value="processing">Mark as processing</option>@endif
                                <option value="completed">Mark as completed</option>
                                    <option value="cancelled">Cancel and return stock</option>
                            </select>
                        </label>
                        <small>Any remaining paid amount is returned as outlet credit.</small>
                        <button class="button button-primary button-wide" type="submit">Update status</button>
                    </form>
                </section>
            @endif
        </aside>
    </div>
@endsection
