<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Staff sign in · Snap ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-body">
    <main class="login-card">
        <a class="brand login-brand" href="{{ route('storefront.index') }}"><span class="brand-mark">S</span><span>snap<span class="brand-light">.erp</span><small>RETAIL OPERATIONS</small></span></a>
        <p class="eyebrow">STAFF PORTAL</p>
        <h1>Welcome back</h1>
        <p class="muted">Sign in to manage your store.</p>
        @if ($errors->any())
            <div class="notice notice-error">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('login.store') }}" class="form-stack">
            @csrf
            <label>Email address<input type="email" name="email" value="{{ old('email') }}" placeholder="you@yourstore.com" autocomplete="username" required autofocus></label>
            <label>Password<input type="password" name="password" placeholder="Enter your password" autocomplete="current-password" required></label>
            <label class="checkbox-label"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
            <button type="submit" class="button button-primary button-wide">Sign in to workspace</button>
        </form>
        <a class="back-to-store" href="{{ route('storefront.index') }}">← Back to online store</a>
    </main>
</body>
</html>
