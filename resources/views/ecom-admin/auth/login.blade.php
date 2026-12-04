<!DOCTYPE html>
<html lang="en">
<head>
    @include('ecom-admin.auth._head')
    <title>Sign in · Store Admin — {{ $shop['name'] }}</title>
</head>
<body class="ea ea-auth">
<div class="ea-login">
    <section class="ea-login-art" aria-hidden="true">
        <div class="ea-login-glow"></div>
        <div class="ea-login-art-inner">
            <span class="ea-logo ea-logo-lg">{{ $shop['initial'] }}</span>
            <p class="ea-eyebrow">{{ $shop['name'] }}</p>
            <h2 class="ea-serif">Run your online store<br>from one place.</h2>
            <ul class="ea-login-points">
                <li>@include('ecom-admin.partials.icon', ['name' => 'bag'])<span>Online orders &amp; fulfilment status</span></li>
                <li>@include('ecom-admin.partials.icon', ['name' => 'cart'])<span>Live carts — who is shopping now</span></li>
                <li>@include('ecom-admin.partials.icon', ['name' => 'users'])<span>Customers &amp; wholesale approvals</span></li>
                <li>@include('ecom-admin.partials.icon', ['name' => 'chart'])<span>Ecommerce sales reports</span></li>
            </ul>
            <div class="ea-stripe"></div>
        </div>
    </section>
    <section class="ea-login-form">
        <form method="POST" action="{{ route('ecom.admin.login.post') }}" class="ea-login-card" novalidate>
            @csrf
            <div class="ea-login-head">
                <span class="ea-logo">{{ $shop['initial'] }}</span>
                <div>
                    <p class="ea-eyebrow">Store Admin</p>
                    <h1 class="ea-serif">Welcome back</h1>
                </div>
            </div>
            <p class="ea-muted">Admin accounts only. This login is separate from the POS: signing in or out here does not affect the POS.</p>

            @if (session('status'))<div class="ea-flash ea-flash-ok">{{ session('status') }}</div>@endif
            @if (session('error'))<div class="ea-flash ea-flash-err">{{ session('error') }}</div>@endif
            @if ($errors->any())<div class="ea-flash ea-flash-err" role="alert">{{ $errors->first() }}</div>@endif

            <label class="ea-field">
                <span>Email</span>
                <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="ea-input" placeholder="you@company.com">
            </label>
            <label class="ea-field">
                <span>Password</span>
                <span class="ea-pass">
                    <input type="password" name="password" required autocomplete="current-password" class="ea-input" id="eaPass" placeholder="••••••••">
                    <button type="button" class="ea-pass-eye" aria-label="Show password" onclick="var p=document.getElementById('eaPass');p.type=p.type==='password'?'text':'password'">@include('ecom-admin.partials.icon', ['name' => 'eye'])</button>
                </span>
            </label>
            <button type="submit" class="ea-btn ea-btn-red ea-btn-block">Sign in @include('ecom-admin.partials.icon', ['name' => 'arrow'])</button>
            @if (Route::has('ecommerce.home'))
                <a href="{{ route('ecommerce.home') }}" class="ea-login-link">← Back to the store</a>
            @endif
        </form>
    </section>
</div>
</body>
</html>
