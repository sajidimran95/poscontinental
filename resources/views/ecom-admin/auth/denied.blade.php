<!DOCTYPE html>
<html lang="en">
<head>
    @include('ecom-admin.auth._head')
    <title>No access · Store Admin</title>
</head>
<body class="ea ea-auth">
<div class="ea-center">
    <div class="ea-card ea-msg">
        <span class="ea-msg-icon">!</span>
        <h1 class="ea-serif">No access to the store admin</h1>
        <p class="ea-muted">{{ $user->name }}, only admin accounts can open the store admin. Sign in with an admin account.</p>
        <form method="POST" action="{{ route('ecom.admin.logout') }}">
            @csrf
            <button class="ea-btn ea-btn-dark" type="submit">Sign in with another account</button>
        </form>
    </div>
</div>
</body>
</html>
