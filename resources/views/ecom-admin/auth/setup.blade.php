<!DOCTYPE html>
<html lang="en">
<head>
    @include('ecom-admin.auth._head')
    <title>Setup needed · Store Admin</title>
</head>
<body class="ea ea-auth">
<div class="ea-center">
    <div class="ea-card ea-msg">
        <span class="ea-msg-icon">⚙</span>
        <h1 class="ea-serif">One setup step left</h1>
        <p class="ea-muted">The store admin needs its database table. Run this once in the project folder, then reload:</p>
        <pre class="ea-code">php artisan migrate</pre>
        <a class="ea-btn ea-btn-dark" href="{{ url()->current() }}">Reload</a>
    </div>
</div>
</body>
</html>
