@extends('layouts.app')

@section('title', 'Credit recovery')
@section('eyebrow', 'ACCOUNTS RECEIVABLE')
@section('heading', 'Credit recovery')
@section('description', 'Track outlet credit balances and record cash, card or bank recoveries.')

@section('content')
    <section class="metric-grid receivable-metrics">
        <article class="metric-card metric-primary">
            <div class="metric-top"><span>TOTAL CREDIT OUTSTANDING</span><span class="metric-icon">Rs</span></div>
            <div class="metric-value">Rs {{ number_format($totalOutstanding, 2) }}</div>
            <div class="metric-foot">Open credit invoices in your account scope</div>
        </article>
        @foreach ($customers as $customer)
            @php($due = (float) ($customer->credit_sales_total ?? 0) - (float) ($customer->credit_paid_total ?? 0) - (float) ($customer->credit_returned_total ?? 0))
            <article class="metric-card">
                <div class="metric-top"><span>{{ strtoupper($customer->name) }}</span><span class="metric-icon icon-orange">{{ $customer->outstanding_orders_count }}</span></div>
                <div class="metric-value">Rs {{ number_format(max(0, $due), 2) }}</div>
                <div class="metric-foot">{{ ucfirst($customer->customer_type) }} · {{ $customer->outstanding_orders_count }} open credit {{ Str::plural('sale', $customer->outstanding_orders_count) }} · Outlet credit Rs {{ number_format((float) $customer->credit_balance, 2) }}</div>
            </article>
        @endforeach
    </section>

    <section class="panel recent-panel">
        <div class="panel-heading"><div><h2>Outstanding credit sales</h2><p>Record a partial or full payment against an invoice.</p></div><span class="panel-tag">{{ $orders->total() }} OPEN</span></div>
        @if ($orders->isEmpty())
            <div class="empty-state"><span class="empty-icon">Rs</span><strong>No credit balance due</strong><p>Credit sales will appear here until they are recovered in full.</p></div>
        @else
            <div class="table-wrap"><table class="data-table receivables-table">
                <thead><tr><th>INVOICE</th><th>RESTAURANT / SHOP</th><th>DATE</th><th>TOTAL</th><th>RECOVERED</th><th>BALANCE DUE</th><th>RECOVERY</th></tr></thead>
                <tbody>
                @foreach ($orders as $order)
                    <tr>
                        <td><a class="table-strong" href="{{ route('admin.orders.show', $order) }}">{{ $order->order_number }}</a></td>
                        <td>{{ $order->customer->name }}</td>
                        <td>{{ $order->created_at->format('M j, Y') }}</td>
                        <td>Rs {{ number_format((float) $order->total, 2) }}</td>
                        <td>Rs {{ number_format((float) $order->paid_amount, 2) }}</td>
                        <td class="table-strong stock-low">Rs {{ number_format($order->balance_due, 2) }}</td>
                        <td>
                            <details class="recovery-details">
                                <summary>Receive payment</summary>
                                <form method="POST" action="{{ route('admin.receivables.payments.store', $order) }}" class="recovery-form">
                                    @csrf
                                    <label>Amount (Rs)<input type="number" name="amount" min="0.01" max="{{ number_format($order->balance_due, 2, '.', '') }}" step="0.01" required></label>
                                    <label>Method<select name="method" required><option value="cash">Cash</option><option value="card">Card</option><option value="bank_transfer">Bank transfer</option></select></label>
                                    <label>Reference <span class="optional">(optional)</span><input name="reference" maxlength="120" placeholder="Receipt / transaction #"></label>
                                    <button class="button button-primary" type="submit">Save recovery</button>
                                </form>
                            </details>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="pagination-wrap">{{ $orders->links() }}</div>
        @endif
    </section>
@endsection
