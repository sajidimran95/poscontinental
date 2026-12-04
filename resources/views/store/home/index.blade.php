@extends('store.layouts.store')

@section('title', $shop['name'].' | '.$shop['tagline'])

@section('content')
@php
    $navBrands = $nav_brands ?? collect();
    $me = auth('customer')->user();
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $meName = $me ? (method_exists($me, 'displayName') ? $me->displayName() : ($me->company_name ?: $me->contact)) : null;
    $img = fn (string $id, int $w = 1800) => 'https://images.unsplash.com/'.$id.'?auto=format&fit=crop&w='.$w.'&q=72';
    $slides = [
        [
            'img' => $img('photo-1586528116311-ad8dd3c8310d'),
            'kicker' => 'Wholesale warehouse · Case-pack pricing',
            'title' => 'Buy by the case.<br><em>Save by the pallet.</em>',
            'sub' => 'Thousands of fast-moving SKUs stocked in our warehouse and ready for your shelves.',
            'cta' => ['Shop All Products', route('ecommerce.shop')],
            'cta2' => ['Quick Order', route('ecommerce.quick_order')],
        ],
        [
            'img' => $img('photo-1553413077-190dd305871c'),
            'kicker' => 'Picked, packed & delivered',
            'title' => 'Your order, on your<br><em>route day.</em>',
            'sub' => 'We pick, pack and deliver straight to your store. Track every order from your account.',
            'cta' => ['See New Arrivals', route('ecommerce.shop', ['new' => 1])],
            'cta2' => ['My Orders', route('ecommerce.account.orders')],
        ],
        [
            'img' => $img('photo-1604719312566-8912e9227c6a'),
            'kicker' => 'This week\'s wholesale deals',
            'title' => 'Fill your shelves with<br><em>top-selling brands.</em>',
            'sub' => 'Tobacco, candy, snacks, drinks and general merchandise at prices made for retailers.',
            'cta' => ['View Promotions', route('ecommerce.promotions')],
            'cta2' => ['All Brands', route('ecommerce.brands')],
        ],
    ];
    $deptBg = ['#1d3f75,#0a1a33', '#c8102e,#7c0c1f', '#c99a2e,#8a6512', '#0f766e,#064e47', '#334155,#0f172a', '#6d28d9,#3b0f86', '#8a5a1a,#4a2e0c', '#475569,#1e293b', '#be123c,#881337', '#0369a1,#0c4a6e', '#15803d,#14532d', '#b45309,#78350f'];
    $railHead = function (string $id, string $eyebrow, string $title, string $href) {
        return '<div class="flex items-end justify-between gap-4 mb-5"><div><div class="gc-eyebrow">'.e($eyebrow).'</div><h2 class="gc-section-title mt-1.5">'.e($title).'</h2></div>'
            .'<div class="flex items-center gap-2 shrink-0"><a href="'.e($href).'" class="gc-link-btn gc-viewall">View all →</a>'
            .'<button type="button" class="gc-rail-btn" data-rail="'.$id.'" data-dir="-1" aria-label="Scroll left">‹</button>'
            .'<button type="button" class="gc-rail-btn" data-rail="'.$id.'" data-dir="1" aria-label="Scroll right">›</button></div></div>';
    };
@endphp

<div class="px-4 lg:px-6 xl:px-8 max-w-[1500px] mx-auto">
    {{-- Greeting --}}
    <div class="flex flex-wrap items-center justify-between gap-3 pt-6 pb-5">
        <div>
            <h1 class="gc-serif text-[24px] md:text-[28px] font-semibold">{{ $greeting }}{{ $meName ? ', '.$meName : '' }} 👋</h1>
            <p class="text-sm text-black/50">Your wholesale prices are live. Let's restock.</p>
        </div>
        <div class="hidden md:flex items-center gap-2 rounded-2xl bg-white border border-line p-1.5 text-[13px] font-bold">
            <span class="px-3 py-1.5 rounded-xl bg-[#13294b] text-white">Wholesale</span>
            <span class="px-3 py-1.5 text-black/50">Licensed B2B · 21+</span>
        </div>
    </div>

    {{-- Hero slider --}}
    <section class="gc-slider" id="gcSlider" aria-roledescription="carousel">
        @foreach($slides as $i => $s)
            <div class="gc-slide {{ $i === 0 ? 'is-on' : '' }}" data-slide>
                <img class="gc-slide__img" src="{{ $s['img'] }}" alt="" @if($i > 0) loading="lazy" @endif onerror="this.style.display='none'">
                <div class="gc-slide__body">
                    <span class="gc-badge">{{ $s['kicker'] }}</span>
                    <h2 class="gc-serif font-semibold text-[36px] md:text-[54px] leading-[1.03] mt-5 [&_em]:text-[#e8c46a]">{!! $s['title'] !!}</h2>
                    <p class="text-white/75 mt-4 text-[16px] max-w-[480px]">{{ $s['sub'] }}</p>
                    <div class="flex flex-wrap gap-3 mt-8">
                        <a href="{{ $s['cta'][1] }}" class="btn-brand inline-flex items-center gap-2">{{ $s['cta'][0] }} <span aria-hidden="true">→</span></a>
                        <a href="{{ $s['cta2'][1] }}" class="inline-flex items-center rounded-xl border border-white/30 bg-white/5 backdrop-blur px-5 py-3 font-bold text-white hover:bg-white/15 transition">{{ $s['cta2'][0] }}</a>
                    </div>
                </div>
            </div>
        @endforeach
        <div class="gc-slider__nav">
            <button type="button" class="gc-slider__arrow" data-slide-prev aria-label="Previous slide">‹</button>
            @foreach($slides as $i => $s)
                <button type="button" class="gc-slider__dot {{ $i === 0 ? 'is-on' : '' }}" data-slide-dot="{{ $i }}" aria-label="Slide {{ $i + 1 }}"><i></i></button>
            @endforeach
            <button type="button" class="gc-slider__arrow" data-slide-next aria-label="Next slide">›</button>
        </div>
        <div class="gc-slider__chips">
            <div class="gc-hero2__chip" style="position:relative"><i>📦</i><div><b>Case &amp; pallet pricing</b><span>Applied to your account</span></div></div>
            <div class="gc-hero2__chip" style="position:relative;animation-delay:-3s"><i>🚚</i><div><b>Route-day delivery</b><span>Picked &amp; packed for you</span></div></div>
        </div>
    </section>

    {{-- Bento shortcuts --}}
    <section class="gc-bento mt-5">
        <a href="{{ route('ecommerce.shop', ['new' => 1]) }}" class="gc-bento__tile" style="background:linear-gradient(140deg,#e0213f,#7c0c1f)">
            <span class="ic"><svg width="22" height="22" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round"><path d="M11 2v4M11 16v4M2 11h4M16 11h4M5 5l2.5 2.5M14.5 14.5L17 17M5 17l2.5-2.5M14.5 7.5L17 5"/></svg></span>
            <span><b class="block text-[17px]">New Arrivals</b><span class="text-[13px] text-white/70">Fresh stock this week →</span></span>
        </a>
        <a href="{{ route('ecommerce.promotions') }}" class="gc-bento__tile" style="background:linear-gradient(140deg,#e8c46a,#b8892a);color:#0a1a33">
            <span class="ic" style="background:rgba(10,26,51,.12)"><svg width="22" height="22" fill="none" stroke="#0a1a33" stroke-width="1.8" stroke-linejoin="round"><path d="M2.5 11V2.5H11l8.5 8.5-8.5 8.5z"/><circle cx="7" cy="7" r="1.4"/></svg></span>
            <span><b class="block text-[17px]">Promotions</b><span class="text-[13px] opacity-70">Volume deals &amp; specials →</span></span>
        </a>
        <a href="{{ route('ecommerce.quick_order') }}" class="gc-bento__tile" style="background:linear-gradient(140deg,#13294b,#0a1a33)">
            <span class="ic"><svg width="22" height="22" fill="none" stroke="#e8c46a" stroke-width="1.8" stroke-linejoin="round"><path d="M12 2L4 12h6l-1 8 8-10h-6z"/></svg></span>
            <span><b class="block text-[17px]">Quick Order</b><span class="text-[13px] text-white/70">Order by SKU in seconds →</span></span>
        </a>
        <a href="{{ route('ecommerce.account.orders') }}" class="gc-bento__tile" style="background:linear-gradient(140deg,#334155,#0f172a)">
            <span class="ic"><svg width="22" height="22" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round"><path d="M18 10a7 7 0 00-12.7-4L4 7.5M4 3.5v4h4M4 12a7 7 0 0012.7 4l1.3-1.5M18 18.5v-4h-4"/></svg></span>
            <span><b class="block text-[17px]">Reorder</b><span class="text-[13px] text-white/70">Repeat a past order →</span></span>
        </a>
    </section>

    {{-- Trust --}}
    <div class="gc-trust mt-5 mb-14">
        <div><span class="gc-trust__ic"><svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 5h11v9H2zM13 8h4l3 3v3h-7"/><circle cx="6" cy="16" r="1.6"/><circle cx="16" cy="16" r="1.6"/></svg></span><span><b class="block text-[15px]">Fast fulfillment</b><span class="text-[13px] text-black/50">Delivered on your route day</span></span></div>
        <div><span class="gc-trust__ic"><svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M11 2l8 4.5v9L11 20l-8-4.5v-9z"/><path d="M3 6.5l8 4.5 8-4.5M11 11v9"/></svg></span><span><b class="block text-[15px]">Case-pack pricing</b><span class="text-[13px] text-black/50">Set for your account</span></span></div>
        <div><span class="gc-trust__ic"><svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M11 2l7 3v5c0 4.5-3 7.5-7 8.5-4-1-7-4-7-8.5V5z"/><path d="M8 10.5l2 2 4-4"/></svg></span><span><b class="block text-[15px]">Genuine brands</b><span class="text-[13px] text-black/50">Direct from makers</span></span></div>
        <div><span class="gc-trust__ic"><svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="9" width="16" height="10" rx="2"/><path d="M7 9V6a4 4 0 018 0v3"/></svg></span><span><b class="block text-[15px]">Licensed B2B</b><span class="text-[13px] text-black/50">Verified retailers 21+</span></span></div>
    </div>

    {{-- How wholesale ordering works --}}
    <section class="mb-14">
        <div class="mb-6"><div class="gc-eyebrow">Simple as 1-2-3-4</div><h2 class="gc-section-title mt-1.5">How wholesale ordering works</h2></div>
        <div class="gc-steps">
            <div class="gc-step"><div class="gc-step__n">1</div><b>Browse the catalog</b><p>Live POS inventory with your account's case-pack pricing.</p></div>
            <div class="gc-step"><div class="gc-step__n">2</div><b>Add cases to cart</b><p>Use the quantity stepper or Quick Order by SKU.</p></div>
            <div class="gc-step"><div class="gc-step__n">3</div><b>Place your order</b><p>Secure checkout. Edit lines until the order is invoiced.</p></div>
            <div class="gc-step"><div class="gc-step__n">4</div><b>Delivered on route day</b><p>Picked, packed and shipped to your store.</p></div>
        </div>
    </section>

    @if($categories->count())
        <section class="mb-14">
            <div class="flex items-end justify-between gap-4 mb-5">
                <div><div class="gc-eyebrow">Departments</div><h2 class="gc-section-title mt-1.5">Shop the warehouse</h2></div>
                <a href="{{ route('ecommerce.shop') }}" class="gc-link-btn">All products →</a>
            </div>
            <div class="gc-dept">
                @foreach($categories->values() as $i => $cat)
                    @php
                        $mono = collect(preg_split('/[^\pL\pN]+/u', (string) $cat->name, -1, PREG_SPLIT_NO_EMPTY))->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('');
                    @endphp
                    <a href="{{ route('ecommerce.category', $cat->id) }}" style="background:linear-gradient(145deg,{{ $deptBg[$i % count($deptBg)] }})">
                        <span class="mono">{{ mb_strtoupper($mono ?: '#') }}</span>
                        <b class="text-[15.5px] leading-tight relative">{{ $cat->name }}</b>
                        <span class="text-[12px] text-white/65 relative mt-0.5">{{ number_format((int) $cat->products_count) }} products →</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <section class="mb-14">
        {!! $railHead('railFeatured', 'Trending now', 'Featured products', route('ecommerce.shop')) !!}
        @include('store.partials.product_grid', ['products' => $featured, 'gridClass' => 'gc-rail', 'gridId' => 'railFeatured'])
    </section>

    {{-- Wholesale banner with photo --}}
    <section class="mb-14 grid lg:grid-cols-[1.15fr_1fr] rounded-[28px] overflow-hidden bg-[#0a1a33] text-white" data-reveal>
        <div class="p-8 md:p-12 flex flex-col justify-center relative">
            <span class="gc-orb" style="width:240px;height:240px;left:-80px;top:-80px;background:radial-gradient(circle,rgba(200,16,46,.4),transparent 70%)"></span>
            <div class="gc-eyebrow relative" style="color:#e8c46a">Bulk program</div>
            <h2 class="gc-serif text-[32px] md:text-[42px] font-semibold leading-tight mt-3 relative">Ordering 10+ cases?<br><span class="text-[#e8c46a]">Let's talk pallet pricing.</span></h2>
            <p class="text-white/65 mt-4 max-w-[460px] relative">Our sales team can quote pallet pricing, special orders and delivery scheduling for your store.</p>
            <div class="flex flex-wrap gap-3 mt-7 relative">
                <a href="{{ route('ecommerce.contact') }}" class="btn-brand">Request a Quote</a>
                <a href="{{ route('ecommerce.quick_order') }}" class="rounded-xl border border-white/25 px-5 py-3 font-bold hover:bg-white/10 transition">Quick Order</a>
            </div>
        </div>
        <div class="relative min-h-[240px] overflow-hidden">
            <img src="{{ $img('photo-1553413077-190dd305871c', 1200) }}" alt="" loading="lazy" class="absolute inset-0 w-full h-full object-cover gc-ken" onerror="this.style.display='none'">
            <div class="absolute inset-0 bg-gradient-to-r from-[#0a1a33] via-[#0a1a33]/30 to-transparent"></div>
            <div class="absolute bottom-6 right-6 gc-hero2__chip" style="position:absolute"><i>🏷️</i><div><b>Pallet pricing</b><span>Ask your sales rep</span></div></div>
        </div>
    </section>

    @if(count($promos))
        <section class="mb-14">
            <div class="flex items-end justify-between gap-4 mb-5">
                <div><div class="gc-eyebrow">Limited time</div><h2 class="gc-section-title mt-1.5">Current promotions</h2></div>
                <a href="{{ route('ecommerce.promotions') }}" class="gc-link-btn">All promotions →</a>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
                @foreach($promos as $p)
                    @include('store.partials.name_card', ['href' => $p['href'], 'name' => $p['title'], 'sub' => $p['sub'], 'count' => $p['count'], 'tag' => $p['tag'], 'variant' => 'red'])
                @endforeach
            </div>
        </section>
    @endif

    <section class="mb-14">
        {!! $railHead('railNew', 'Just landed', 'New arrivals', route('ecommerce.shop', ['new' => 1])) !!}
        @include('store.partials.product_grid', ['products' => $new_arrivals, 'gridClass' => 'gc-rail', 'gridId' => 'railNew'])
    </section>

    @if($navBrands->count())
        <div class="gc-ticker mb-14" aria-label="Brands">
            <div class="gc-ticker__track">
                @foreach([0, 1] as $copy)
                    @foreach($navBrands->take(16) as $brand)
                        <a href="{{ route('ecommerce.shop', ['brand' => $brand->id]) }}" class="gc-ticker__item" @if($copy) aria-hidden="true" tabindex="-1" @endif>{{ $brand->name }}</a>
                    @endforeach
                @endforeach
            </div>
        </div>
    @elseif($categories->count())
        <div class="gc-ticker mb-14" aria-hidden="true">
            <div class="gc-ticker__track">
                @foreach([0, 1, 2] as $copy)
                    @foreach($categories as $cat)<span class="gc-ticker__item">{{ $cat->name }}</span>@endforeach
                @endforeach
            </div>
        </div>
    @endif

    {{-- Parallax photo band --}}
    <section class="gc-band mb-14" data-reveal>
        <img src="{{ $img('photo-1586528116311-ad8dd3c8310d', 1800) }}" alt="" loading="lazy" class="gc-band__img" data-parallax onerror="this.remove()">
        <div class="gc-band__body">
            <div class="gc-eyebrow" style="color:#ffd98a">Stocked &amp; ready to ship</div>
            <h2 class="gc-serif text-[30px] md:text-[44px] font-semibold leading-[1.05] mt-3">One warehouse.<br>Everything your shelves need.</h2>
            <div class="gc-band__stats">
                @if($categories->count())<div><b data-count="{{ $categories->count() }}">{{ $categories->count() }}</b><span>Departments</span></div>@endif
                @if($navBrands->count())<div><b data-count="{{ $navBrands->count() }}">{{ $navBrands->count() }}</b><span>Brands</span></div>@endif
                <div><b>21+</b><span>Verified buyers</span></div>
            </div>
            <a href="{{ route('ecommerce.shop') }}" class="inline-flex mt-7 rounded-xl bg-white text-[#0a1a33] px-6 py-3 font-bold hover:bg-[#ffe9b0] transition">Browse all products →</a>
        </div>
    </section>

    <section class="mb-6">
        {!! $railHead('railBest', 'Most reordered', 'Best sellers', route('ecommerce.shop')) !!}
        @include('store.partials.product_grid', ['products' => $best_sellers, 'gridClass' => 'gc-rail', 'gridId' => 'railBest'])
    </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // Hero slider: cross-fade + slow zoom, auto-advances every 6.5s.
    const root = document.getElementById('gcSlider');
    if (root) {
        const slides = [...root.querySelectorAll('[data-slide]')];
        const dots = [...root.querySelectorAll('[data-slide-dot]')];
        let i = 0, timer = null;
        const show = (n) => {
            i = (n + slides.length) % slides.length;
            slides.forEach((s, k) => s.classList.toggle('is-on', k === i));
            dots.forEach((d, k) => { d.classList.remove('is-on'); void d.offsetWidth; d.classList.toggle('is-on', k === i); });
        };
        const play = () => { clearInterval(timer); timer = setInterval(() => show(i + 1), 6500); };
        root.querySelector('[data-slide-next]')?.addEventListener('click', () => { show(i + 1); play(); });
        root.querySelector('[data-slide-prev]')?.addEventListener('click', () => { show(i - 1); play(); });
        dots.forEach((d) => d.addEventListener('click', () => { show(Number(d.dataset.slideDot)); play(); }));
        root.addEventListener('mouseenter', () => clearInterval(timer));
        root.addEventListener('mouseleave', play);
        play();
    }
    // Product rails: arrow buttons scroll one "page"; they dim at the ends
    // and hide when everything already fits.
    const rails = new Set();
    document.querySelectorAll('[data-rail]').forEach((btn) => {
        const rail = document.getElementById(btn.dataset.rail);
        if (!rail) return;
        rails.add(rail);
        btn.addEventListener('click', () => {
            const step = Math.max(rail.clientWidth * 0.9, 200) * Number(btn.dataset.dir);
            rail.scrollTo({ left: rail.scrollLeft + step, behavior: 'smooth' });
        });
    });
    const sync = (rail) => {
        const max = rail.scrollWidth - rail.clientWidth;
        document.querySelectorAll('[data-rail="' + rail.id + '"]').forEach((b) => {
            b.hidden = max <= 4;
            b.disabled = Number(b.dataset.dir) < 0 ? rail.scrollLeft <= 4 : rail.scrollLeft >= max - 4;
        });
    };
    rails.forEach((rail) => {
        rail.addEventListener('scroll', () => sync(rail), { passive: true });
        sync(rail);
    });
    window.addEventListener('resize', () => rails.forEach(sync));
})();
</script>
@endpush
