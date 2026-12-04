<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Wholesale Account') — {{ $shop['name'] }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: { brand: '#c8102e', ink: '#0f1b2d', slatebar: '#0a1a33', navy: '#0a1a33', navy2: '#13294b', gold: '#c99a2e' },
                    fontFamily: { sans: ['Plus Jakarta Sans', 'system-ui', 'sans-serif'], serif: ['Fraunces', 'Georgia', 'serif'] }
                }
            }
        }
    </script>
    <style>
        body { font-family: "Plus Jakarta Sans", system-ui, sans-serif; -webkit-font-smoothing: antialiased; }
        .input-w {
            width: 100%; border: 1px solid #d4d4d4; border-radius: 8px; padding: .75rem .9rem; font-size: .875rem;
            background: #fff; outline: none;
        }
        .input-w:focus { border-color: #c8102e; box-shadow: 0 0 0 3px rgba(200,16,46,.15); }
        .btn-brand { background:#c8102e;color:#fff;font-weight:600;border-radius:8px;padding:.75rem 1.5rem; }
        .btn-brand:hover { background:#a50d26; }
        .step-dot { width:10px;height:10px;border-radius:999px;background:#555; }
        .step-dot.active { background:#c8102e; }
        .step-panel { display:none; }
        .step-panel.active { display:block; }
    </style>
    @stack('head')
</head>
<body class="antialiased bg-white text-ink">
@hasSection('inline_flash')
@else
@if(session('error'))
    <div class="bg-rose-50 text-rose-800 text-sm text-center py-2">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div class="bg-rose-50 text-rose-800 text-sm text-center py-2">{{ $errors->first() }}</div>
@endif
@endif
@yield('content')
@stack('scripts')
</body>
</html>
