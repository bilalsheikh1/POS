@extends('layouts.app')

@section('title', 'Overview')
@section('eyebrow', 'YOUR BUSINESS AT A GLANCE')
@section('heading', 'Good day, '.strtok(auth()->user()->name, ' ').'.')
@section('description', 'Here is what is happening across your store today.')
@section('actions')
    <a class="button button-primary" href="{{ route('admin.pos.index') }}">＋ New sale</a>
@endsection

@section('content')
    <section class="metric-grid">
        <article class="metric-card metric-primary">
            <div class="metric-top"><span>PAID SALES TODAY</span><span class="metric-icon">Rs</span></div>
            <div class="metric-value">Rs {{ number_format((float) $todaySales, 0) }}</div>
            <div class="metric-foot"><span class="metric-positive">●</span> Across {{ $branchCount }} {{ Str::plural('branch', $branchCount) }}</div>
        </article>
        <article class="metric-card">
            <div class="metric-top"><span>ORDERS TODAY</span><span class="metric-icon icon-blue">OR</span></div>
            <div class="metric-value">{{ number_format($todayOrders) }}</div>
            <div class="metric-foot">In-store and online orders</div>
        </article>
        <article class="metric-card">
            <div class="metric-top"><span>NEEDS ATTENTION</span><span class="metric-icon icon-orange">!</span></div>
            <div class="metric-value">{{ number_format($pendingOrders) }}</div>
            <div class="metric-foot"><a href="{{ route('admin.orders.index', ['approval_status' => 'pending']) }}">Orders awaiting approval →</a></div>
        </article>
        <article class="metric-card">
            <div class="metric-top"><span>ACTIVE PRODUCTS</span><span class="metric-icon icon-purple">PR</span></div>
            <div class="metric-value">{{ number_format($activeProducts) }}</div>
            <div class="metric-foot">{{ $lowStock }} {{ Str::plural('item', $lowStock) }} at low stock</div>
        </article>
    </section>

    <section class="dashboard-grid">
        <article class="panel chart-panel">
            <div class="panel-heading"><div><h2>Sales overview</h2><p>Paid revenue · last 7 days</p></div><span class="panel-tag">PKR</span></div>
            @php($maxSales = max((float) $salesByDay->max('total'), 1))
            <div class="chart-bars">
                @for ($offset = 6; $offset >= 0; $offset--)
                    @php($date = now()->subDays($offset)->toDateString())
                    @php($amount = (float) ($salesByDay->get($date)->total ?? 0))
                    <div class="chart-column">
                        <span class="chart-value">{{ $amount > 0 ? number_format($amount / 1000, 1).'k' : '' }}</span>
                        <div class="chart-track"><div class="chart-bar {{ $offset === 0 ? 'today' : '' }}" style="height: {{ $amount > 0 ? max(8, ($amount / $maxSales) * 100) : 3 }}%"></div></div>
                        <span class="chart-label">{{ now()->subDays($offset)->format('D') }}</span>
                    </div>
                @endfor
            </div>
        </article>
        <article class="panel quick-panel">
            <div class="panel-heading"><div><h2>Quick actions</h2><p>Common store tasks</p></div></div>
            <div class="quick-actions">
                <a href="{{ route('admin.pos.index') }}"><span class="quick-icon quick-green">+</span><span><strong>Start a sale</strong><small>Open the POS terminal</small></span><b>→</b></a>
                <a href="{{ route('admin.products.index') }}"><span class="quick-icon quick-blue">P</span><span><strong>Add a product</strong><small>Update your catalog</small></span><b>→</b></a>
                <a href="{{ route('admin.inventory.index') }}"><span class="quick-icon quick-orange">S</span><span><strong>Manage stock</strong><small>Adjust or transfer inventory</small></span><b>→</b></a>
                <a href="{{ route('admin.reports.index') }}"><span class="quick-icon quick-orange">R</span><span><strong>View reports</strong><small>Profit, sales and outlet performance</small></span><b>→</b></a>
            </div>
        </article>
    </section>

    <section class="panel recent-panel">
        <div class="panel-heading"><div><h2>Recent orders</h2><p>Your latest store activity</p></div><a class="text-link" href="{{ route('admin.orders.index') }}">View all orders →</a></div>
        @if ($recentOrders->isEmpty())
            <div class="empty-state"><span class="empty-icon">OR</span><strong>No orders yet</strong><p>New POS sales and online orders will show up here.</p><a href="{{ route('admin.pos.index') }}" class="button button-secondary">Make your first sale</a></div>
        @else
            <div class="table-wrap"><table class="data-table">
                <thead><tr><th>ORDER</th><th>CUSTOMER</th><th>CHANNEL</th><th>BRANCH</th><th>APPROVAL / STATUS</th><th>TOTAL</th></tr></thead>
                <tbody>
                @foreach ($recentOrders as $order)
                    <tr>
                        <td><a class="table-strong" href="{{ route('admin.orders.show', $order) }}">{{ $order->order_number }}</a><small>{{ $order->created_at->format('M j, g:i a') }}</small></td>
                        <td>{{ $order->customer?->name ?? 'Walk-in customer' }}</td>
                        <td><span class="channel-tag">{{ $order->source === 'pos' ? 'In store' : 'Online' }}</span></td>
                        <td>{{ $order->branch->name }}</td>
                        <td><span class="status-pill status-{{ $order->approval_status }}">{{ ucfirst($order->approval_status) }}</span><small>{{ ucfirst($order->status) }}</small></td>
                        <td class="table-strong">Rs {{ number_format((float) $order->total, 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
@endsection
