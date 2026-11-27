@extends('layouts.app')

@section('title', 'Reports')
@section('eyebrow', 'REPORTS & ANALYTICS')
@section('heading', 'Business reports')
@section('description', 'Review sales, returns, collections, stock and profit for the selected period.')

@section('content')
    <form method="GET" action="{{ route('admin.reports.index') }}" class="panel report-filter">
        <div class="report-filter-heading">
            <div><h2>Choose report period</h2><p>Filter by date, outlet and branch.</p></div>
            <span class="panel-tag">LIVE REPORT</span>
        </div>
        <div class="report-filter-fields">
            <label>From<input type="date" name="start_date" value="{{ $filters['start_date'] }}" required></label>
            <label>To<input type="date" name="end_date" value="{{ $filters['end_date'] }}" required></label>
            <label>Restaurant / shop
                <select name="customer_id">
                    <option value="">{{ $isAdmin ? 'All restaurants and shops' : 'All assigned outlets' }}</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}" @selected(($filters['customer_id'] ?? null) == $customer->id)>{{ $customer->name }} · {{ ucfirst($customer->customer_type) }}{{ $customer->is_active ? '' : ' · Inactive' }}</option>
                    @endforeach
                </select>
            </label>
            <label>Branch
                <select name="branch_id">
                    <option value="">All branches</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? null) == $branch->id)>{{ $branch->name }}{{ $branch->is_active ? '' : ' · Inactive' }}</option>
                    @endforeach
                </select>
            </label>
            <div class="report-filter-actions">
                <button class="button button-primary" type="submit">Run report</button>
                <a class="button button-secondary" href="{{ route('admin.reports.index') }}">Reset</a>
            </div>
        </div>
    </form>

    @if ($isAdmin)
        <div class="report-period-note">Profit and loss is calculated from invoice totals, recorded returns, cost snapshots and operating expenses. Canceled orders are excluded.</div>
    @else
        <div class="report-period-note">These figures include only outlets assigned to your staff account. Cost and profit information is restricted to administrators.</div>
    @endif

    <section class="report-metric-grid">
        <article class="report-metric-card report-metric-primary">
            <span>NET SALES</span>
            <strong>Rs {{ number_format($financials['net_sales'], 2) }}</strong>
            <small>{{ number_format($financials['order_count']) }} orders · after returns</small>
        </article>
        <article class="report-metric-card">
            <span>SALES RETURNS</span>
            <strong>Rs {{ number_format($financials['returns'], 2) }}</strong>
            <small>Recorded in this period</small>
        </article>
        <article class="report-metric-card">
            <span>PAYMENTS RECEIVED</span>
            <strong>Rs {{ number_format($financials['payments_received'], 2) }}</strong>
            <small>Cash, card and bank collections</small>
        </article>
        <article class="report-metric-card">
            <span>OUTSTANDING</span>
            <strong>Rs {{ number_format($financials['outstanding'], 2) }}</strong>
            <small>Current open invoice balances</small>
        </article>
        @if ($isAdmin)
            <article class="report-metric-card">
                <span>GROSS PROFIT</span>
                <strong>Rs {{ number_format($financials['gross_profit'], 2) }}</strong>
                <small>Net sales less net cost of goods</small>
            </article>
            <article class="report-metric-card">
                <span>OPERATING EXPENSES</span>
                <strong>Rs {{ number_format($financials['expenses'], 2) }}</strong>
                <small>Expenses dated in this period</small>
            </article>
            <article class="report-metric-card {{ $financials['net_profit'] < 0 ? 'report-metric-loss' : 'report-metric-positive' }}">
                <span>NET PROFIT / LOSS</span>
                <strong>Rs {{ number_format($financials['net_profit'], 2) }}</strong>
                <small>Gross profit less operating expenses</small>
            </article>
            <article class="report-metric-card">
                <span>INVENTORY VALUE TODAY</span>
                <strong>Rs {{ number_format($inventoryValue, 2) }}</strong>
                <small>Current stock at product cost</small>
            </article>
        @else
            <article class="report-metric-card">
                <span>ORDERS TO PROCESS</span>
                <strong>{{ number_format($financials['pending_count']) }}</strong>
                <small>Pending or processing</small>
            </article>
        @endif
    </section>

    <div class="report-content-grid {{ $isAdmin ? '' : 'report-single-grid' }}">
        @if ($isAdmin)
            <section class="panel report-panel">
                <div class="panel-heading"><div><h2>Profit & loss</h2><p>{{ \Illuminate\Support\Carbon::parse($filters['start_date'])->format('M j, Y') }} – {{ \Illuminate\Support\Carbon::parse($filters['end_date'])->format('M j, Y') }}</p></div><span class="panel-tag">PKR</span></div>
                <div class="report-statement">
                    <div><span>Gross sales before discounts</span><strong>Rs {{ number_format($financials['gross_sales'], 2) }}</strong></div>
                    <div class="report-subtract"><span>Discounts</span><strong>− Rs {{ number_format($financials['discounts'], 2) }}</strong></div>
                    <div><span>Sales after discounts</span><strong>Rs {{ number_format($financials['sales_after_discounts'], 2) }}</strong></div>
                    <div class="report-subtract"><span>Sales returns</span><strong>− Rs {{ number_format($financials['returns'], 2) }}</strong></div>
                    <div class="report-subtotal"><span>Net sales</span><strong>Rs {{ number_format($financials['net_sales'], 2) }}</strong></div>
                    <div><span>Cost of goods sold</span><strong>Rs {{ number_format($financials['sales_cost'], 2) }}</strong></div>
                    <div class="report-credit"><span>Returned goods cost</span><strong>− Rs {{ number_format($financials['returned_cost'], 2) }}</strong></div>
                    <div class="report-subtotal"><span>Net cost of goods sold</span><strong>Rs {{ number_format($financials['net_cost'], 2) }}</strong></div>
                    <div class="report-profit"><span>Gross profit</span><strong>Rs {{ number_format($financials['gross_profit'], 2) }}</strong></div>
                    <div class="report-subtract"><span>Operating expenses</span><strong>− Rs {{ number_format($financials['expenses'], 2) }}</strong></div>
                    <div class="report-net-profit {{ $financials['net_profit'] < 0 ? 'report-net-loss' : '' }}"><span>Net profit / loss</span><strong>Rs {{ number_format($financials['net_profit'], 2) }}</strong></div>
                </div>
                @if ($estimatedCostLines > 0 || $missingCostLines > 0)
                    <div class="report-cost-note">
                        @if ($estimatedCostLines > 0)
                            {{ number_format($estimatedCostLines) }} historical cost entries are estimates based on the product cost recorded when this report feature was enabled.
                        @endif
                        @if ($missingCostLines > 0)
                            {{ number_format($missingCostLines) }} sale or return line items do not have a cost snapshot and are excluded from cost of goods sold.
                        @endif
                    </div>
                @endif
            </section>
        @endif

        <section class="panel report-panel">
            <div class="panel-heading"><div><h2>Sales by outlet</h2><p>Sales and returns for each restaurant or shop</p></div></div>
            @if ($salesByOutlet->isEmpty())
                <div class="empty-state"><strong>No sales in this period</strong><p>Try a different date range or outlet.</p></div>
            @else
                <div class="table-wrap">
                    <table class="data-table report-table">
                        <thead><tr><th>OUTLET</th><th>ORDERS</th><th>SALES</th><th>RETURNS</th><th>NET SALES</th></tr></thead>
                        <tbody>
                            @foreach ($salesByOutlet as $row)
                                <tr>
                                    <td class="table-strong">{{ $row->customer?->name ?? 'Unknown outlet' }}</td>
                                    <td>{{ number_format($row->order_count) }}</td>
                                    <td>Rs {{ number_format((float) $row->sales_after_discounts, 2) }}</td>
                                    <td>Rs {{ number_format((float) $row->return_total, 2) }}</td>
                                    <td class="table-strong">Rs {{ number_format((float) $row->net_sales, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    <div class="report-content-grid {{ $isAdmin ? '' : 'report-single-grid' }}">
        <section class="panel report-panel">
            <div class="panel-heading"><div><h2>Sales by branch</h2><p>Sales from {{ $filters['start_date'] }} to {{ $filters['end_date'] }}</p></div></div>
            @if ($salesByBranch->isEmpty())
                <div class="empty-state"><strong>No branch sales in this period</strong><p>Completed sales will appear here.</p></div>
            @else
                <div class="table-wrap">
                    <table class="data-table report-table">
                        <thead><tr><th>BRANCH</th><th>ORDERS</th><th>SALES</th></tr></thead>
                        <tbody>
                            @foreach ($salesByBranch as $row)
                                <tr><td class="table-strong">{{ $row->branch?->name ?? 'Unknown branch' }}</td><td>{{ number_format($row->order_count) }}</td><td class="table-strong">Rs {{ number_format((float) $row->sales_total, 2) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if ($isAdmin)
            <section class="panel report-panel">
                <div class="panel-heading"><div><h2>Sales by employee</h2><p>POS sales recorded by each staff account</p></div></div>
                @if ($salesByEmployee->isEmpty())
                    <div class="empty-state"><strong>No staff sales in this period</strong><p>Sales attributed to employees will appear here.</p></div>
                @else
                    <div class="table-wrap">
                        <table class="data-table report-table">
                            <thead><tr><th>EMPLOYEE</th><th>ORDERS</th><th>SALES</th></tr></thead>
                            <tbody>
                                @foreach ($salesByEmployee as $row)
                                    <tr><td class="table-strong">{{ $row->createdBy?->name ?? 'Former employee' }}<small>{{ $row->createdBy?->employee_code }}</small></td><td>{{ number_format($row->order_count) }}</td><td class="table-strong">Rs {{ number_format((float) $row->sales_total, 2) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif
    </div>

    @if ($isAdmin)
        <section class="panel report-panel report-inventory-panel">
            <div class="panel-heading"><div><h2>Inventory snapshot</h2><p>Current on-hand quantity and cost value; outlet filters do not change stock valuation.</p></div><span class="panel-tag">CURRENT STOCK</span></div>
            @if ($lowStock->isEmpty())
                <div class="empty-state"><strong>No low-stock products</strong><p>Items at or below 5 base units will appear here.</p></div>
            @else
                <div class="table-wrap">
                    <table class="data-table report-table">
                        <thead><tr><th>PRODUCT</th><th>VARIANT</th><th>BRANCH</th><th>ON HAND</th></tr></thead>
                        <tbody>
                            @foreach ($lowStock as $stock)
                                <tr>
                                    <td class="table-strong">{{ $stock->variant->product->name }}</td>
                                    <td>{{ $stock->variant->name }}</td>
                                    <td>{{ $stock->branch->name }}</td>
                                    <td class="{{ (float) $stock->qty_base <= 5 ? 'stock-low' : '' }}">{{ number_format((float) $stock->qty_base, 3) }} {{ $stock->variant->baseUnit->short_name }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="panel report-expenses-panel">
            <div class="panel-heading"><div><h2>Operating expenses</h2><p>Record expenses so net profit includes rent, utilities, transport and other costs.</p></div><span class="panel-tag">P&L INPUT</span></div>
            <p class="report-expense-scope">Business-wide expenses are included in unfiltered totals. When an outlet or branch is selected, only expenses assigned to that outlet or branch are included.</p>
            <form method="POST" action="{{ route('admin.reports.expenses.store') }}" class="report-expense-form">
                @csrf
                <input type="hidden" name="report_start_date" value="{{ $filters['start_date'] }}">
                <input type="hidden" name="report_end_date" value="{{ $filters['end_date'] }}">
                <input type="hidden" name="report_customer_id" value="{{ $filters['customer_id'] ?? '' }}">
                <input type="hidden" name="report_branch_id" value="{{ $filters['branch_id'] ?? '' }}">
                <label>Category<input name="category" required maxlength="80" placeholder="Rent, utilities, transport"></label>
                <label>Description<input name="description" maxlength="255" placeholder="Optional details"></label>
                <label>Amount (Rs)<input name="amount" type="number" step="0.01" min="0.01" required></label>
                <label>Expense date<input name="expense_date" type="date" value="{{ $filters['end_date'] }}" required></label>
                <label>Branch
                    <select name="branch_id">
                        <option value="">Business-wide</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? null) == $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Outlet <span class="optional">(optional)</span>
                    <select name="customer_id">
                        <option value="">Business-wide</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(($filters['customer_id'] ?? null) == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="button button-primary" type="submit">Record expense</button>
            </form>

            <div class="report-expense-list">
                <div class="report-expense-list-heading"><strong>Expenses in selected period</strong><span>Showing up to 50 entries</span></div>
                @forelse ($expenses as $expense)
                    <article class="report-expense-row">
                        <div class="report-expense-summary">
                            <span><strong>{{ $expense->category }}</strong><small>{{ $expense->expense_date->format('M j, Y') }} · {{ $expense->description ?: 'No description' }} · {{ $expense->branch?->name ?? 'Business-wide' }}{{ $expense->customer ? ' · '.$expense->customer->name : '' }}</small></span>
                            <strong>Rs {{ number_format((float) $expense->amount, 2) }}</strong>
                        </div>
                        <div class="report-expense-actions">
                            <details>
                                <summary class="button button-secondary">Edit</summary>
                                <form method="POST" action="{{ route('admin.reports.expenses.update', $expense) }}" class="report-expense-edit-form">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="report_start_date" value="{{ $filters['start_date'] }}">
                                    <input type="hidden" name="report_end_date" value="{{ $filters['end_date'] }}">
                                    <input type="hidden" name="report_customer_id" value="{{ $filters['customer_id'] ?? '' }}">
                                    <input type="hidden" name="report_branch_id" value="{{ $filters['branch_id'] ?? '' }}">
                                    <label>Category<input name="category" value="{{ $expense->category }}" required maxlength="80"></label>
                                    <label>Description<input name="description" value="{{ $expense->description }}" maxlength="255"></label>
                                    <label>Amount (Rs)<input name="amount" type="number" step="0.01" min="0.01" value="{{ $expense->amount }}" required></label>
                                    <label>Expense date<input name="expense_date" type="date" value="{{ $expense->expense_date->toDateString() }}" required></label>
                                    <label>Branch
                                        <select name="branch_id">
                                            <option value="">Business-wide</option>
                                            @foreach ($branches as $branch)
                                                <option value="{{ $branch->id }}" @selected($expense->branch_id === $branch->id)>{{ $branch->name }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label>Outlet
                                        <select name="customer_id">
                                            <option value="">Business-wide</option>
                                            @foreach ($customers as $customer)
                                                <option value="{{ $customer->id }}" @selected($expense->customer_id === $customer->id)>{{ $customer->name }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <button class="button button-primary" type="submit">Save expense</button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('admin.reports.expenses.destroy', $expense) }}" data-confirm="{{ 'Delete the '.$expense->category.' expense of Rs '.number_format((float) $expense->amount, 2).'?' }}">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="report_start_date" value="{{ $filters['start_date'] }}">
                                <input type="hidden" name="report_end_date" value="{{ $filters['end_date'] }}">
                                <input type="hidden" name="report_customer_id" value="{{ $filters['customer_id'] ?? '' }}">
                                <input type="hidden" name="report_branch_id" value="{{ $filters['branch_id'] ?? '' }}">
                                <button class="button button-danger" type="submit">Delete</button>
                            </form>
                        </div>
                    </article>
                @empty
                    <div class="report-expense-empty">No operating expenses recorded for this period.</div>
                @endforelse
            </div>
        </section>
    @endif
@endsection
