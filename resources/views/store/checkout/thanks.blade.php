@extends('store.layouts.store')
@section('title', 'Order confirmed')

@push('head')
<style>
    .ty { position: relative; overflow: hidden; isolation: isolate; border-radius: 32px; color: #fff; text-align: center; padding: 56px 24px 40px;
        background: radial-gradient(600px 340px at 50% 0%, rgba(232,196,106,.22), transparent 65%), radial-gradient(500px 360px at 0% 100%, rgba(200,16,46,.35), transparent 65%), linear-gradient(160deg, #13294b, #0a1a33 60%, #06122a); box-shadow: 0 40px 80px -40px rgba(10,26,51,.7); }
    .ty::after { content: ''; position: absolute; inset: 0; z-index: -1; background-image: radial-gradient(rgba(255,255,255,.1) 1px, transparent 1.3px); background-size: 24px 24px; -webkit-mask-image: radial-gradient(ellipse at 50% 30%, #000 10%, transparent 70%); mask-image: radial-gradient(ellipse at 50% 30%, #000 10%, transparent 70%); }
    .ty-canvas { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; z-index: 3; }

    /* success badge */
    .ty-badge { position: relative; width: 120px; height: 120px; margin: 0 auto 26px; }
    .ty-badge__disc { position: absolute; inset: 0; border-radius: 50%; background: linear-gradient(145deg, #22c55e, #15803d); box-shadow: 0 18px 40px -10px rgba(34,197,94,.6), inset 0 2px 0 rgba(255,255,255,.3); transform: scale(0); animation: tyPop .6s cubic-bezier(.2,1.6,.4,1) .15s forwards; }
    .ty-badge svg { position: absolute; inset: 0; margin: auto; width: 60px; height: 60px; }
    .ty-badge svg path { stroke-dasharray: 60; stroke-dashoffset: 60; animation: tyDraw .55s cubic-bezier(.6,0,.3,1) .65s forwards; }
    @keyframes tyDraw { to { stroke-dashoffset: 0; } }
    .ty-badge__ring { position: absolute; inset: 0; border-radius: 50%; border: 3px solid rgba(34,197,94,.6); opacity: 0; animation: tyRing 2.4s ease-out .5s infinite; }
    .ty-badge__ring:nth-child(2) { animation-delay: 1.3s; }
    @keyframes tyPop { to { transform: scale(1); } }
    @keyframes tyRing { 0% { transform: scale(1); opacity: .9; } 100% { transform: scale(1.9); opacity: 0; } }

    .ty-rise { opacity: 0; transform: translateY(18px); animation: tyRise .7s cubic-bezier(.2,.8,.2,1) forwards; animation-delay: var(--d, 0s); }
    @keyframes tyRise { to { opacity: 1; transform: none; } }
    .ty-title { font-family: Fraunces, Georgia, serif; font-weight: 600; font-size: clamp(32px, 5vw, 52px); line-height: 1.05; letter-spacing: -.02em; }
    .ty-title em { font-style: italic; color: #e8c46a; }
    .ty-pill { display: inline-flex; align-items: center; gap: 10px; padding: 9px 16px; border-radius: 999px; background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.16); font-weight: 700; font-size: 14px; backdrop-filter: blur(6px); }
    .ty-pill b { color: #e8c46a; }

    /* warehouse -> store delivery scene */
    .ty-scene { position: relative; height: 120px; max-width: 640px; margin: 34px auto 6px; }
    .ty-road { position: absolute; left: 0; right: 0; bottom: 18px; height: 3px; border-radius: 3px; background: repeating-linear-gradient(90deg, rgba(232,196,106,.7) 0 16px, transparent 16px 30px); animation: tyRoad .9s linear infinite; }
    @keyframes tyRoad { to { background-position: -30px 0; } }
    .ty-place { position: absolute; bottom: 22px; display: flex; flex-direction: column; align-items: center; gap: 4px; font-size: 11px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; color: rgba(255,255,255,.6); }
    .ty-place--from { left: 0; }
    .ty-place--to { right: 0; }
    .ty-place svg { width: 54px; height: 54px; }
    .ty-truck { position: absolute; bottom: 20px; left: 64px; width: 96px; animation: tyDrive 5.5s cubic-bezier(.45,0,.55,1) 1.2s infinite; }
    .ty-truck .wheel { transform-box: fill-box; transform-origin: center; animation: tySpin .5s linear infinite; }
    @keyframes tyDrive { 0% { left: 64px; opacity: 0; } 8% { opacity: 1; } 70% { left: calc(100% - 170px); opacity: 1; } 82%, 100% { left: calc(100% - 170px); opacity: 0; } }
    @keyframes tySpin { to { transform: rotate(360deg); } }
    .ty-box { position: absolute; left: 82px; bottom: 74px; width: 18px; height: 16px; border-radius: 3px; background: #c99a2e; box-shadow: inset 0 0 0 2px rgba(0,0,0,.15); opacity: 0; animation: tyDrop 5.5s ease-in 1.2s infinite; }
    .ty-box::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 2px; margin-left: -1px; background: rgba(0,0,0,.2); }
    .ty-box--2 { left: 104px; animation-delay: 1.35s; background: #e0213f; }
    @keyframes tyDrop { 0% { opacity: 0; transform: translateY(-30px); } 4% { opacity: 1; } 10% { transform: translateY(18px); opacity: 1; } 13%, 100% { transform: translateY(18px); opacity: 0; } }

    /* progress timeline */
    .ty-steps { position: relative; display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; max-width: 680px; margin: 30px auto 0; }
    .ty-steps::before, .ty-steps::after { content: ''; position: absolute; top: 19px; left: 12.5%; right: 12.5%; height: 3px; border-radius: 3px; background: rgba(255,255,255,.14); }
    .ty-steps::after { right: auto; width: 0; background: linear-gradient(90deg, #22c55e, #e8c46a); animation: tyFill 1.4s cubic-bezier(.2,.8,.2,1) 1.3s forwards; }
    @keyframes tyFill { to { width: 25%; } }
    .ty-step { position: relative; z-index: 1; display: flex; flex-direction: column; align-items: center; gap: 8px; font-size: 12.5px; font-weight: 700; color: rgba(255,255,255,.55); }
    .ty-step i { width: 40px; height: 40px; border-radius: 50%; display: grid; place-items: center; background: #13294b; border: 2px solid rgba(255,255,255,.18); font-style: normal; }
    .ty-step i svg { width: 18px; height: 18px; }
    .ty-step.is-done { color: #fff; }
    .ty-step.is-done i { background: #22c55e; border-color: #22c55e; }
    .ty-step.is-now { color: #e8c46a; }
    .ty-step.is-now i { border-color: #e8c46a; color: #e8c46a; animation: tyNow 1.8s ease-in-out 2.4s infinite; }
    @keyframes tyNow { 0%, 100% { box-shadow: 0 0 0 0 rgba(232,196,106,.5); } 50% { box-shadow: 0 0 0 9px rgba(232,196,106,0); } }

    .ty-actions a, .ty-actions button { transition: transform .2s, background .2s, box-shadow .2s; }
    .ty-actions a:hover, .ty-actions button:hover { transform: translateY(-2px); }
    @media (max-width: 640px) {
        .ty { border-radius: 24px; padding: 44px 16px 30px; }
        .ty-steps { grid-template-columns: repeat(2, 1fr); row-gap: 18px; }
        .ty-steps::before, .ty-steps::after { display: none; }
        .ty-truck { width: 78px; }
        .ty-place svg { width: 44px; height: 44px; }
    }
    @media (prefers-reduced-motion: reduce) {
        .ty *, .ty *::before, .ty *::after { animation-duration: .001ms !important; animation-iteration-count: 1 !important; animation-delay: 0s !important; }
        .ty-truck { left: 50%; opacity: 1; }
    }
</style>
@endpush

@section('content')
<div class="max-w-[1100px] mx-auto px-4 py-8 md:py-12">
    <section class="ty" aria-labelledby="tyTitle">
        <canvas class="ty-canvas" id="tyConfetti" aria-hidden="true"></canvas>

        <div class="ty-badge" aria-hidden="true">
            <span class="ty-badge__ring"></span><span class="ty-badge__ring"></span>
            <span class="ty-badge__disc"></span>
            <svg viewBox="0 0 52 52" fill="none" stroke="#fff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 27l8 8 16-17"/></svg>
        </div>

        <div class="ty-rise text-[12px] font-extrabold tracking-[.22em] uppercase text-[#e8c46a]" style="--d:.7s">Order placed</div>
        <h1 class="ty-title mt-3 ty-rise" id="tyTitle" style="--d:.8s">Thank you! <em>We're on it.</em></h1>
        <p class="text-white/70 mt-3 max-w-xl mx-auto ty-rise" style="--d:.9s">Your order has been received and our warehouse team is getting it ready for your route-day delivery.</p>

        <div class="mt-6 flex flex-wrap justify-center gap-2.5 ty-rise" style="--d:1s">
            <span class="ty-pill">Order <b>{{ $order->order_number }}</b></span>
            @if(isset($order->total))
                <span class="ty-pill">Total <b>${{ number_format((float) $order->total, 2) }}</b></span>
            @endif
        </div>

        <div class="ty-scene" aria-hidden="true">
            <div class="ty-road"></div>
            <div class="ty-place ty-place--from">
                <svg viewBox="0 0 54 54" fill="none"><path d="M5 22L27 8l22 14v26H5z" fill="#13294b" stroke="#e8c46a" stroke-width="2"/><rect x="15" y="30" width="24" height="18" fill="#0a1a33" stroke="#e8c46a" stroke-width="2"/><path d="M15 36h24M15 42h24" stroke="#e8c46a" stroke-width="1.5"/></svg>
                Warehouse
            </div>
            <span class="ty-box"></span><span class="ty-box ty-box--2"></span>
            <svg class="ty-truck" viewBox="0 0 96 44">
                <rect x="2" y="6" width="58" height="28" rx="4" fill="#fff"/>
                <rect x="2" y="25" width="58" height="4" fill="#c8102e"/>
                <text x="31" y="20" text-anchor="middle" font-size="7.5" font-weight="800" fill="#13294b" font-family="Arial" letter-spacing=".5">WHOLESALE</text>
                <path d="M60 13h18l14 12v9H60z" fill="#e8c46a"/>
                <path d="M66 16h10l8 8H66z" fill="#13294b" opacity=".8"/>
                <g class="wheel"><circle cx="20" cy="36" r="6" fill="#0a1a33" stroke="#fff" stroke-width="2"/><path d="M20 31v10M15 36h10" stroke="#fff" stroke-width="1.2"/></g>
                <g class="wheel"><circle cx="76" cy="36" r="6" fill="#0a1a33" stroke="#fff" stroke-width="2"/><path d="M76 31v10M71 36h10" stroke="#fff" stroke-width="1.2"/></g>
            </svg>
            <div class="ty-place ty-place--to">
                <svg viewBox="0 0 54 54" fill="none"><rect x="7" y="20" width="40" height="28" fill="#13294b" stroke="#fff" stroke-width="2"/><path d="M4 20l5-11h36l5 11z" fill="#c8102e" stroke="#fff" stroke-width="2"/><rect x="21" y="32" width="12" height="16" fill="#e8c46a"/><rect x="11" y="26" width="7" height="7" fill="#fff" opacity=".7"/><rect x="36" y="26" width="7" height="7" fill="#fff" opacity=".7"/></svg>
                Your store
            </div>
        </div>

        <div class="ty-steps ty-rise" style="--d:1.1s">
            <div class="ty-step is-done"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></i>Order received</div>
            <div class="ty-step is-now"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/></svg></i>Picking &amp; packing</div>
            <div class="ty-step"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M3 6h11v10H3z"/><path d="M14 9h4l3 3v4h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/></svg></i>Out for delivery</div>
            <div class="ty-step"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M4 10l8-6 8 6v10H4z"/><path d="M9 20v-6h6v6"/></svg></i>Delivered</div>
        </div>

        <div class="mt-9 flex flex-wrap justify-center gap-3 ty-actions ty-rise" style="--d:1.25s">
            <a href="{{ route('ecommerce.track', ['token' => $meta->tracking_token]) }}" class="inline-flex items-center gap-2 rounded-xl bg-[#c8102e] text-white px-6 py-3 text-sm font-bold shadow-lg shadow-red-900/30 hover:bg-[#a50d26]">Track order →</a>
            <a href="{{ route('ecommerce.account.orders.show', $order) }}" class="inline-flex items-center rounded-xl bg-white text-[#0a1a33] px-6 py-3 text-sm font-bold hover:bg-[#ffe9b0]">View order details</a>
            <a href="{{ route('ecommerce.shop') }}" class="inline-flex items-center rounded-xl border border-white/25 px-6 py-3 text-sm font-bold hover:bg-white/10">Continue shopping</a>
        </div>

        <div class="mt-6 text-[13px] text-white/55 ty-rise" style="--d:1.35s">
            Tracking token:
            <code class="bg-white/10 border border-white/15 px-2 py-1 rounded-lg text-white/85">{{ $meta->tracking_token }}</code>
            <button type="button" class="ml-1 font-bold text-[#e8c46a] hover:underline" data-copy="{{ $meta->tracking_token }}">Copy</button>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    document.querySelector('[data-copy]')?.addEventListener('click', function () {
        const btn = this;
        const done = () => { btn.textContent = 'Copied ✓'; setTimeout(() => { btn.textContent = 'Copy'; }, 1800); };
        if (navigator.clipboard) navigator.clipboard.writeText(btn.dataset.copy).then(done).catch(() => {});
    });

    // Confetti burst in the brand colours (skipped for reduced motion).
    const canvas = document.getElementById('tyConfetti');
    if (!canvas || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const ctx = canvas.getContext('2d');
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const size = () => { canvas.width = canvas.offsetWidth * dpr; canvas.height = canvas.offsetHeight * dpr; };
    size();
    window.addEventListener('resize', size);
    const colors = ['#c8102e', '#ffffff', '#e8c46a', '#1d3f75', '#22c55e'];
    const W = () => canvas.width, H = () => canvas.height;
    const make = (n, x) => Array.from({ length: n }, () => ({
        x: x * W(), y: H() * 0.22,
        vx: (Math.random() - 0.5) * 14 * dpr, vy: (-Math.random() * 13 - 4) * dpr,
        w: (6 + Math.random() * 6) * dpr, h: (8 + Math.random() * 8) * dpr,
        r: Math.random() * Math.PI, vr: (Math.random() - 0.5) * 0.3,
        c: colors[(Math.random() * colors.length) | 0], life: 0,
    }));
    let parts = [];
    setTimeout(() => { parts = parts.concat(make(90, 0.5)); }, 700);
    setTimeout(() => { parts = parts.concat(make(50, 0.2), make(50, 0.8)); }, 1100);
    const start = performance.now();
    (function tick(t) {
        ctx.clearRect(0, 0, W(), H());
        parts.forEach((p) => {
            p.vy += 0.32 * dpr; p.vx *= 0.99; p.x += p.vx; p.y += p.vy; p.r += p.vr; p.life++;
            ctx.save();
            ctx.globalAlpha = Math.max(0, 1 - p.life / 160);
            ctx.translate(p.x, p.y); ctx.rotate(p.r);
            ctx.fillStyle = p.c; ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h * Math.abs(Math.cos(p.r * 2)));
            ctx.restore();
        });
        parts = parts.filter((p) => p.life < 160 && p.y < H() + 40);
        if (t - start < 6000 || parts.length) requestAnimationFrame(tick);
        else ctx.clearRect(0, 0, W(), H());
    })(start);
})();
</script>
@endpush
