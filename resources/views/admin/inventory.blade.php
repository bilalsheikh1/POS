@extends('layouts.app')

@section('title', 'Inventory')
@section('eyebrow', 'STOCK CONTROL')
@section('heading', 'Inventory')
@section('description', 'Receive supplier deliveries, track stock, make adjustments and transfer between branches.')
@section('actions')
    @if ($branches->isNotEmpty())
        <form method="GET" action="{{ route('admin.inventory.index') }}" class="inline-branch-select">
            <span>VIEWING</span>
            <select name="branch_id" onchange="this.form.submit()">@foreach ($branches as $storeBranch)<option value="{{ $storeBranch->id }}" @selected($branch?->id === $storeBranch->id)>{{ $storeBranch->name }}</option>@endforeach</select>
        </form>
    @endif
@endsection

@section('content')
    <section class="panel inventory-panel">
        <div class="panel-heading"><div><h2>Current stock</h2><p>{{ $branch?->name ?? 'No active branch' }} · quantities shown in base units</p></div><span class="panel-tag">{{ $stocks->count() }} VARIANTS</span></div>
        @if ($stocks->isEmpty())
            <div class="empty-state"><strong>No stock records</strong><p>Create a product and add opening stock to start tracking inventory.</p><a class="button button-secondary" href="{{ route('admin.products.index') }}">Go to products</a></div>
        @else
            <div class="table-wrap"><table class="data-table">
                <thead><tr><th>PRODUCT</th><th>SKU</th><th>BRANCH</th><th>ON HAND</th><th>COST VALUE</th><th>STATUS</th></tr></thead>
                <tbody>
                @foreach ($stocks as $stock)
                    @php($onHand = (float) $stock->qty_base)
                    <tr><td class="table-strong">{{ $stock->variant->product->name }}<small>{{ $stock->variant->name }}</small></td><td>{{ $stock->variant->sku }}</td><td>{{ $stock->branch->name }}</td><td class="table-strong">{{ number_format($onHand, 3) }} {{ $stock->variant->baseUnit->short_name }}</td><td>Rs {{ number_format($onHand * (float) $stock->variant->cost_price, 2) }}</td><td><span class="status-pill {{ $onHand <= 0 ? 'status-cancelled' : ($onHand <= 5 ? 'status-pending' : 'status-completed') }}">{{ $onHand <= 0 ? 'Out of stock' : ($onHand <= 5 ? 'Low stock' : 'In stock') }}</span></td></tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </section>

    <section class="panel stock-receive-panel">
        <div class="panel-heading"><div><h2>Receive supplier delivery</h2><p>Record incoming products. Quantities are entered in each product's base unit.</p></div><span class="quick-icon quick-green">↓</span></div>
        @if ($branches->isEmpty() || $variants->isEmpty())
            <div class="notice notice-error stock-receive-empty">Add an active branch and at least one product before receiving stock.</div>
        @else
            <form method="POST" action="{{ route('admin.inventory.receipts.store') }}" class="stock-receive-form">
                @csrf
                <div class="form-grid">
                    <label>Supplier name<input name="supplier_name" value="{{ old('supplier_name') }}" required maxlength="120" placeholder="e.g. City Wholesale"></label>
                    <label>Supplier invoice / reference <span class="optional">(optional)</span><input name="supplier_reference" value="{{ old('supplier_reference') }}" maxlength="100" placeholder="e.g. INV-2048"></label>
                    <label>Receive into branch<select name="branch_id" required>@foreach ($branches as $storeBranch)<option value="{{ $storeBranch->id }}" @selected(old('branch_id', $branch?->id) == $storeBranch->id)>{{ $storeBranch->name }}</option>@endforeach</select></label>
                    <label>Note <span class="optional">(optional)</span><input name="notes" value="{{ old('notes') }}" maxlength="1000" placeholder="Delivery details"></label>
                </div>
                <div class="receipt-lines-heading"><strong>Delivery items</strong><span>Quantity in base unit · purchase cost per base unit</span></div>
                <div class="receipt-lines" data-receipt-items>
                    <div class="receipt-line">
                        <label>Product<select name="items[0][variant_id]" required>
                            @foreach ($variants as $variant)<option value="{{ $variant->id }}">{{ $variant->product->name }} · {{ $variant->name }} ({{ $variant->baseUnit->short_name }})</option>@endforeach
                        </select></label>
                        <label>Quantity<input name="items[0][quantity]" type="number" step="0.001" min="0.001" required placeholder="0.000"></label>
                        <label>Cost / base unit (Rs)<input name="items[0][unit_cost]" type="number" step="0.01" min="0" required placeholder="0.00"></label>
                        <button class="receipt-remove" type="button" data-remove-receipt-line aria-label="Remove item" disabled>×</button>
                    </div>
                </div>
                <template data-receipt-line-template>
                    <div class="receipt-line">
                        <label>Product<select name="items[__INDEX__][variant_id]" required>
                            @foreach ($variants as $variant)<option value="{{ $variant->id }}">{{ $variant->product->name }} · {{ $variant->name }} ({{ $variant->baseUnit->short_name }})</option>@endforeach
                        </select></label>
                        <label>Quantity<input name="items[__INDEX__][quantity]" type="number" step="0.001" min="0.001" required placeholder="0.000"></label>
                        <label>Cost / base unit (Rs)<input name="items[__INDEX__][unit_cost]" type="number" step="0.01" min="0" required placeholder="0.00"></label>
                        <button class="receipt-remove" type="button" data-remove-receipt-line aria-label="Remove item">×</button>
                    </div>
                </template>
                <div class="receipt-actions">
                    <button class="button button-secondary" type="button" data-add-receipt-line>＋ Add another product</button>
                    <button class="button button-primary" type="submit">Receive delivery & update stock</button>
                </div>
            </form>
        @endif
    </section>

    <div class="inventory-actions-grid">
        <section class="panel action-form-panel">
            <div class="panel-heading"><div><h2>Adjust stock</h2><p>Positive adds stock; negative removes it.</p></div><span class="quick-icon quick-orange">±</span></div>
            <form method="POST" action="{{ route('admin.inventory.adjust') }}" class="form-stack">
                @csrf
                <label>Branch<select name="branch_id" required>@foreach ($branches as $storeBranch)<option value="{{ $storeBranch->id }}" @selected($branch?->id === $storeBranch->id)>{{ $storeBranch->name }}</option>@endforeach</select></label>
                <label>Product / variant<select name="variant_id" required>@foreach ($variants as $variant)<option value="{{ $variant->id }}">{{ $variant->product->name }} · {{ $variant->name }} ({{ $variant->sku }})</option>@endforeach</select></label>
                <label>Quantity change<input type="number" name="quantity_change" step="0.001" required placeholder="e.g. 12 or -2"></label>
                <button class="button button-secondary button-wide" type="submit">Record adjustment</button>
            </form>
        </section>
        @if ($branches->count() > 1)
            <section class="panel action-form-panel">
                <div class="panel-heading"><div><h2>Branch transfer</h2><p>Move stock between locations.</p></div><span class="quick-icon quick-blue">↔</span></div>
                <form method="POST" action="{{ route('admin.inventory.transfers.store') }}" class="form-stack">
                    @csrf
                    <div class="form-grid">
                        <label>From<select name="from_branch_id" required>@foreach ($branches as $storeBranch)<option value="{{ $storeBranch->id }}" @selected($branch?->id === $storeBranch->id)>{{ $storeBranch->name }}</option>@endforeach</select></label>
                        <label>To<select name="to_branch_id" required>@foreach ($branches as $storeBranch)<option value="{{ $storeBranch->id }}" @selected($storeBranch->id !== $branch?->id)>{{ $storeBranch->name }}</option>@endforeach</select></label>
                    </div>
                    <label>Product / variant<select name="variant_id" required>@foreach ($variants as $variant)<option value="{{ $variant->id }}">{{ $variant->product->name }} · {{ $variant->name }}</option>@endforeach</select></label>
                    <label>Quantity in base units<input type="number" name="quantity" step="0.001" min="0.001" required placeholder="e.g. 6"></label>
                    <button class="button button-secondary button-wide" type="submit">Transfer stock</button>
                </form>
            </section>
        @endif
    </div>

    @if ($receipts->isNotEmpty())
        <section class="panel recent-panel">
            <div class="panel-heading"><div><h2>Recent supplier receipts</h2><p>Stock received into your branches</p></div></div>
            <div class="table-wrap"><table class="data-table">
                <thead><tr><th>RECEIPT</th><th>SUPPLIER</th><th>REFERENCE</th><th>BRANCH</th><th>ITEMS</th><th>TOTAL COST</th><th>RECEIVED</th></tr></thead>
                <tbody>
                @foreach ($receipts as $receipt)
                    <tr>
                        <td class="table-strong">{{ $receipt->receipt_number }}</td>
                        <td>{{ $receipt->supplier_name }}</td>
                        <td>{{ $receipt->supplier_reference ?? '—' }}</td>
                        <td>{{ $receipt->branch->name }}</td>
                        <td>{{ $receipt->items->count() }} {{ Str::plural('item', $receipt->items->count()) }}</td>
                        <td class="table-strong">Rs {{ number_format((float) $receipt->total_cost, 2) }}</td>
                        <td>{{ $receipt->received_at->format('M j, Y · g:i a') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </section>
    @endif

    @if ($movements->isNotEmpty())
        <section class="panel recent-panel">
            <div class="panel-heading"><div><h2>Stock movement history</h2><p>Latest sales, receipts, adjustments and branch transfers</p></div><span class="panel-tag">LATEST 25</span></div>
            <div class="table-wrap"><table class="data-table">
                <thead><tr><th>DATE</th><th>PRODUCT</th><th>BRANCH</th><th>MOVEMENT</th><th>QUANTITY</th><th>REFERENCE</th><th>STAFF</th></tr></thead>
                <tbody>
                @foreach ($movements as $movement)
                    <tr>
                        <td>{{ $movement->created_at->format('M j, Y · g:i a') }}</td>
                        <td class="table-strong">{{ $movement->variant->product->name }}<small>{{ $movement->variant->sku }}</small></td>
                        <td>{{ $movement->branch->name }}</td>
                        <td><span class="channel-tag">{{ ucwords(str_replace('_', ' ', $movement->type)) }}</span></td>
                        <td class="table-strong {{ (float) $movement->qty_base < 0 ? 'stock-low' : '' }}">{{ (float) $movement->qty_base > 0 ? '+' : '' }}{{ number_format((float) $movement->qty_base, 3) }} {{ $movement->variant->baseUnit->short_name }}</td>
                        <td>{{ $movement->reference_type ? ucwords(str_replace('_', ' ', $movement->reference_type)).($movement->reference_id ? ' #'.$movement->reference_id : '') : '—' }}</td>
                        <td>{{ $movement->createdBy?->name ?? 'System' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </section>
    @endif

    @if ($transfers->isNotEmpty())
        <section class="panel recent-panel">
            <div class="panel-heading"><div><h2>Recent transfers</h2><p>Latest stock movements across branches</p></div></div>
            <div class="table-wrap"><table class="data-table"><thead><tr><th>TRANSFER</th><th>PRODUCT</th><th>ROUTE</th><th>QUANTITY</th><th>STATUS</th><th>DATE</th></tr></thead>
                <tbody>@foreach ($transfers as $transfer)@foreach ($transfer->items as $item)
                    <tr><td class="table-strong">{{ $transfer->transfer_number }}</td><td>{{ $item->variant->product->name }}</td><td>{{ $transfer->fromBranch->name }} → {{ $transfer->toBranch->name }}</td><td>{{ number_format((float) $item->qty_base, 3) }}</td><td><span class="status-pill status-{{ $transfer->status }}">{{ ucfirst($transfer->status) }}</span></td><td>{{ $transfer->created_at->format('M j, Y') }}</td></tr>
                @endforeach @endforeach</tbody>
            </table></div>
        </section>
    @endif
@endsection
