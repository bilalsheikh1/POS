@extends('layouts.app')

@section('title', 'Orders')
@section('eyebrow', 'SALES CHANNELS')
@section('heading', auth()->user()->isAdmin() ? 'All orders' : 'Outlet orders')
@section('description')
    @if (auth()->user()->isAdmin())
        All online orders and in-store sales across your business.
    @else
        Orders for {{ auth()->user()->customers->pluck('name')->join(', ') }}.
    @endif
@endsection

@section('content')
    <section class="panel recent-panel">
        <div class="panel-heading"><div><h2>{{ auth()->user()->isAdmin() ? 'All orders' : 'This outlet only' }}</h2><p>Showing the latest {{ $orders->count() }} orders</p></div><span class="panel-tag">{{ $pendingApprovalCount }} AWAITING APPROVAL</span></div>
        <form method="GET" action="{{ route('admin.orders.index') }}" class="order-approval-filter">
            <label>Approval status
                <select name="approval_status">
                    <option value="" @selected($approvalFilter === '')>All orders</option>
                    <option value="pending" @selected($approvalFilter === 'pending')>Awaiting approval</option>
                    <option value="approved" @selected($approvalFilter === 'approved')>Approved</option>
                    <option value="rejected" @selected($approvalFilter === 'rejected')>Rejected</option>
                </select>
            </label>
            <button class="button button-secondary" type="submit">Filter</button>
        </form>
        @if ($orders->isEmpty())
            <div class="empty-state"><span class="empty-icon">OR</span><strong>Your order book is empty</strong><p>Sales from the POS and online store will appear here.</p><a class="button button-primary" href="{{ route('admin.pos.index') }}">Start a sale</a></div>
        @else
            <div class="table-wrap"><table class="data-table orders-table">
                <thead><tr><th>ORDER</th><th>CUSTOMER</th><th>CHANNEL</th><th>BRANCH</th><th>ITEMS</th><th>APPROVAL</th><th>ORDER STATUS</th><th>TOTAL</th><th>PAID</th><th>BALANCE DUE</th><th></th></tr></thead>
                <tbody>
                @foreach ($orders as $order)
                    <tr>
                        <td><a class="table-strong" href="{{ route('admin.orders.show', $order) }}">{{ $order->order_number }}</a><small>{{ $order->created_at->format('M j, Y · g:i a') }}</small></td>
                        <td>{{ $order->customer?->name ?? 'Walk-in' }}<small>{{ $order->source === 'online' ? $order->contact_name.' · '.$order->contact_phone : ($order->customer?->phone ?? 'No phone provided') }}</small></td>
                        <td><span class="channel-tag">{{ $order->source === 'pos' ? 'In store' : 'Online' }}</span></td>
                        <td>{{ $order->branch->name }}</td>
                        <td>{{ $order->items->sum('quantity') }} items</td>
                        <td>
                            <span class="status-pill status-{{ $order->approval_status }}">{{ ucfirst($order->approval_status) }}</span>
                            @if ($order->approval_comment)<small>{{ \Illuminate\Support\Str::limit($order->approval_comment, 50) }}</small>@endif
                        </td>
                        <td><span class="status-pill status-{{ $order->status }}">{{ ucfirst($order->status) }}</span></td>
                        <td class="table-strong">Rs {{ number_format((float) $order->total, 2) }}</td>
                        <td>Rs {{ number_format((float) $order->paid_amount, 2) }}</td>
                        <td class="{{ $order->balance_due > 0 ? 'stock-low' : '' }}">Rs {{ number_format($order->balance_due, 2) }}</td>
                        <td><a href="{{ route('admin.orders.show', $order) }}" class="table-action">Details →</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
@endsection
