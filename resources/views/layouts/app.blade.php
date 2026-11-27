<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Workspace') · Snap ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-body">
<div class="app-shell">
    <aside class="sidebar">
        <a class="brand" href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('admin.orders.index') }}">
            <span class="brand-mark">S</span>
            <span>snap<span class="brand-light">.erp</span><small>RETAIL OPERATIONS</small></span>
        </a>
        <div class="nav-caption">WORKSPACE</div>
        <nav class="side-nav">
            @if (auth()->user()->isAdmin())
                <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"><span class="nav-icon">OV</span> Overview</a>
            @endif
            <a href="{{ route('admin.pos.index') }}" class="{{ request()->routeIs('admin.pos.*') ? 'active' : '' }}"><span class="nav-icon">POS</span> Point of sale</a>
            <a href="{{ route('admin.orders.index') }}" class="{{ request()->routeIs('admin.orders.*') ? 'active' : '' }}"><span class="nav-icon">OR</span> {{ auth()->user()->isAdmin() ? 'All orders' : 'Outlet orders' }}</a>
            <a href="{{ route('admin.returns.index') }}" class="{{ request()->routeIs('admin.returns.*') ? 'active' : '' }}"><span class="nav-icon">RT</span> Sales returns</a>
            <a href="{{ route('admin.receivables.index') }}" class="{{ request()->routeIs('admin.receivables.*') ? 'active' : '' }}"><span class="nav-icon">Rs</span> Credit recovery</a>
            <a href="{{ route('admin.reports.index') }}" class="{{ request()->routeIs('admin.reports.*') ? 'active' : '' }}"><span class="nav-icon">RP</span> Reports</a>
            @if (auth()->user()->isAdmin())
                <a href="{{ route('admin.customers.index') }}" class="{{ request()->routeIs('admin.customers.*') ? 'active' : '' }}"><span class="nav-icon">AC</span> Restaurants & shops</a>
                <a href="{{ route('admin.staff.index') }}" class="{{ request()->routeIs('admin.staff.*') ? 'active' : '' }}"><span class="nav-icon">TM</span> Sales staff</a>
                <a href="{{ route('admin.products.index') }}" class="{{ request()->routeIs('admin.products.*') ? 'active' : '' }}"><span class="nav-icon">PR</span> Products</a>
                <a href="{{ route('admin.inventory.index') }}" class="{{ request()->routeIs('admin.inventory.*') ? 'active' : '' }}"><span class="nav-icon">ST</span> Inventory</a>
                <a href="{{ route('admin.branches.index') }}" class="{{ request()->routeIs('admin.branches.*') ? 'active' : '' }}"><span class="nav-icon">BR</span> Branches</a>
            @endif
        </nav>
        <div class="sidebar-bottom">
            <a class="store-link" href="{{ route('storefront.index') }}" target="_blank" rel="noreferrer">Open online store <span>↗</span></a>
            <div class="user-chip">
                <span class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                <span class="user-name">{{ auth()->user()->name }}<small>{{ auth()->user()->isAdmin() ? 'Administrator' : 'Sales staff' }}</small></span>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="logout-button" aria-label="Log out">↪</button></form>
            </div>
        </div>
    </aside>
    <main class="main-panel">
        <header class="topbar">
            <div class="mobile-brand"><span class="brand-mark">S</span> snap.erp</div>
            <div class="topbar-meta"><span class="live-dot"></span> System operational <span class="topbar-divider"></span>{{ now()->format('D, M j, Y') }}</div>
        </header>
        <div class="page-wrap">
            @if (session('success'))
                <div class="notice notice-success">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="notice notice-error">
                    <strong>Please check the following:</strong>
                    <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif
            <div class="page-heading">
                <div><p class="eyebrow">@yield('eyebrow', 'SNAP ERP')</p><h1>@yield('heading', 'Overview')</h1><p class="page-description">@yield('description')</p></div>
                <div class="heading-actions">@yield('actions')</div>
            </div>
            @yield('content')
        </div>
    </main>
</div>
</body>
</html>
