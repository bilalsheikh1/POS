@extends('layouts.app')

@section('title', 'Branches')
@section('eyebrow', 'STORE LOCATIONS')
@section('heading', 'Branches')
@section('description', 'Add locations and move inventory between your stores.')

@section('content')
    <div class="catalog-admin-grid">
        <section class="panel product-create-panel">
            <div class="panel-heading"><div><h2>Add a branch</h2><p>New branches start with zero stock.</p></div><span class="panel-tag">NEW LOCATION</span></div>
            <form method="POST" action="{{ route('admin.branches.store') }}" class="form-stack">
                @csrf
                <label>Branch name<input name="name" value="{{ old('name') }}" required maxlength="120" placeholder="e.g. Gulberg Store"></label>
                <label>Branch code<input name="code" value="{{ old('code') }}" required maxlength="24" placeholder="e.g. GULBERG-01"></label>
                <label>Address <span class="optional">(optional)</span><input name="address" value="{{ old('address') }}" maxlength="255" placeholder="Area, city"></label>
                <button class="button button-primary button-wide" type="submit">Add branch</button>
            </form>
        </section>
        <section class="panel product-list-panel">
            <div class="panel-heading"><div><h2>Your locations</h2><p>{{ $branches->count() }} {{ Str::plural('branch', $branches->count()) }} in your network</p></div><span class="panel-tag">LOCATIONS</span></div>
            @if ($branches->isEmpty())
                <div class="empty-state"><strong>No branches found</strong><p>Add a location to manage stock.</p></div>
            @else
                <div class="product-list">
                    @foreach ($branches as $branch)
                        <article class="catalog-product">
                            <span class="catalog-product-icon">BR</span>
                            <div class="catalog-product-main">
                                <strong>{{ $branch->name }}</strong>
                                <small>{{ $branch->code }} @if($branch->address)· {{ $branch->address }}@endif</small>
                                <div class="catalog-stock"><span>{{ $branch->stocks_count }} stock records · {{ number_format((float) $branch->stocks_sum_qty_base, 3) }} units on hand</span><span class="status-pill {{ $branch->is_active ? 'status-completed' : 'status-cancelled' }}">{{ $branch->is_active ? 'Active' : 'Inactive' }}</span></div>
                            </div>
                        </article>
                    @endforeach
                </div>
                @if ($branches->count() > 1)
                    <div class="branch-transfer-hint"><strong>Move products between stores</strong><p>Use Inventory → Branch transfer to dispatch available stock to another location.</p><a class="text-link" href="{{ route('admin.inventory.index') }}">Open inventory →</a></div>
                @endif
            @endif
        </section>
    </div>
@endsection
