@extends('layouts.app')

@section('title', 'Sales returns')
@section('eyebrow', 'INVENTORY & ACCOUNTS')
@section('heading', 'Sales returns')
@section('description', 'Find an outlet invoice by invoice number, sale date or contact phone, then record returned goods.')
@section('actions')
    <a class="button button-secondary" href="{{ route('admin.orders.index') }}">All orders</a>
@endsection

@section('content')
    <section class="panel recent-panel">
        <div class="panel-heading"><div><h2>Find an invoice</h2><p>Search only shows outlet orders you are allowed to manage.</p></div><span class="panel-tag">RETURN LOOKUP</span></div>
        <form method="GET" action="{{ route('admin.returns.index') }}" class="form-grid" style="padding: 0 18px 18px">
            <label>Invoice number<input name="invoice" value="{{ $filters['invoice'] ?? '' }}" maxlength="80" placeholder="e.g. POS-20261124-000001"></label>
            <label>Contact phone<input name="phone" value="{{ $filters['phone'] ?? '' }}" maxlength="40" placeholder="Search customer phone"></label>
            <label>From date<input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}"></label>
            <label>To date<input type="date" name="to_date" value="{{ $filters['to_date'] ?? '' }}"></label>
            <div class="field-full"><button class="button button-primary" type="submit">Search invoices</button> <a class="button button-secondary" href="{{ route('admin.returns.index') }}">Clear</a></div>
        </form>
    </section>

    <section class="panel recent-panel">
        <div class="panel-heading"><div><h2>Eligible outlet invoices</h2><p>{{ $orders->total() }} matching orders</p></div><span class="panel-tag">{{ $orders->count() }} SHOWN</span></div>
        @if ($orders->isEmpty())
            <div class="empty-state"><span class="empty-icon">RT</span><strong>No matching outlet invoices</strong><p>Try another invoice number, date or phone number.</p></div>
        @else
            <div class="table-wrap"><table class="data-table">
                <thead><tr><th>INVOICE</th><th>RESTAURANT / SHOP</th><th>CONTACT PHONE</th><th>DATE</th><th>BRANCH</th><th>INVOICE TOTAL</th><th>RETURNED</th><th>BALANCE DUE</th><th></th></tr></thead>
                <tbody>
                @foreach ($orders as $order)
                    <tr>
                        <td><a class="table-strong" href="{{ route('admin.orders.show', $order) }}">{{ $order->order_number }}</a></td>
                        <td>{{ $order->customer->name }}</td>
                        <td>{{ $order->contact_phone ?: ($order->customer->phone ?: '—') }}</td>
                        <td>{{ $order->created_at->format('M j, Y') }}</td>
                        <td>{{ $order->branch->name }}</td>
                        <td>Rs {{ number_format((float) $order->total, 2) }}</td>
                        <td>Rs {{ number_format((float) ($order->sales_returns_sum_total_amount ?? 0), 2) }}</td>
                        <td class="{{ $order->balance_due > 0 ? 'stock-low' : '' }}">Rs {{ number_format($order->balance_due, 2) }}</td>
                        <td><a class="table-action" href="{{ route('admin.returns.create', $order) }}">Record return →</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="pagination-wrap">{{ $orders->links() }}</div>
        @endif
    </section>
@endsection
