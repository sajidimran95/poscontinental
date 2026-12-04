@php
    // Photo banner shown at the top of inner store pages.
    // Params: title, eyebrow?, sub?, img? (1-3 or full URL), crumbs? [[label, url|null]], chips? [string], deskOnly? bool, slim? bool
    $phImages = [
        1 => 'https://images.unsplash.com/photo-1553413077-190dd305871c?auto=format&fit=crop&w=1800&q=70',
        2 => 'https://images.unsplash.com/photo-1586528116311-ad8dd3c8310d?auto=format&fit=crop&w=1800&q=70',
        3 => 'https://images.unsplash.com/photo-1604719312566-8912e9227c6a?auto=format&fit=crop&w=1800&q=70',
    ];
    $phImg = $img ?? 1;
    $phSrc = is_int($phImg) ? ($phImages[$phImg] ?? $phImages[1]) : $phImg;
    $phCrumbs = $crumbs ?? [];
    $phChips = $chips ?? [];
@endphp
<section @class(['gc-ph', 'gc-ph--desk' => ! empty($deskOnly), 'gc-ph--slim' => ! empty($slim)])>
    <div class="gc-ph__media" aria-hidden="true">
        <img src="{{ $phSrc }}" alt="" class="gc-ph__img" loading="eager" onerror="this.remove()">
        <span class="gc-ph__grid"></span>
        <span class="gc-ph__beam"></span>
        <span class="gc-ph__crate gc-ph__crate--a"></span>
        <span class="gc-ph__crate gc-ph__crate--b"></span>
        <span class="gc-ph__crate gc-ph__crate--c"></span>
    </div>
    <div class="gc-ph__body">
        <nav class="gc-ph__crumbs" aria-label="Breadcrumb">
            <a href="{{ url('/') }}">Home</a>
            @foreach($phCrumbs as $c)
                <span>/</span>
                @if(! empty($c[1]))<a href="{{ $c[1] }}">{{ $c[0] }}</a>@else<b>{{ $c[0] }}</b>@endif
            @endforeach
        </nav>
        @if(! empty($eyebrow))<div class="gc-ph__eyebrow"><i></i>{{ $eyebrow }}</div>@endif
        <h1 class="gc-ph__title">{{ $title }}</h1>
        @if(! empty($sub))<p class="gc-ph__sub">{{ $sub }}</p>@endif
        @if(count($phChips))
            <div class="gc-ph__chips">
                @foreach($phChips as $k => $chip)
                    <span class="gc-ph__chip" style="animation-delay: {{ $k * 0.12 + 0.25 }}s">{{ $chip }}</span>
                @endforeach
            </div>
        @endif
    </div>
    <span class="gc-ph__stripe" aria-hidden="true"></span>
</section>
