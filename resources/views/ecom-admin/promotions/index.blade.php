@extends('ecom-admin.layouts.app')

@section('title', 'Promotions')

@section('actions')
    <a href="{{ route('ecom.admin.promotions.create') }}" class="ea-btn ea-btn-red">@include('ecom-admin.partials.icon', ['name' => 'plus']) <span>New promotion</span></a>
@endsection

@section('content')
    <p class="ea-intro">Promotions show on the store home page and on the products they cover. A discount lowers the store price while the promotion runs.</p>

    <div class="ea-tabs" role="tablist">
        @foreach (['all' => 'All', 'Running' => 'Running', 'Scheduled' => 'Scheduled', 'Ended' => 'Ended', 'Off' => 'Off'] as $key => $label)
            <a role="tab" href="{{ route('ecom.admin.promotions', $key === 'all' ? [] : ['show' => $key]) }}" @class(['ea-tab', 'is-on' => $filter === $key])>
                {{ $label }} <b>{{ $key === 'all' ? $total : ($counts[$key] ?? 0) }}</b>
            </a>
        @endforeach
    </div>

    @if ($promotions->isEmpty())
        <div class="ea-card ea-empty-card">
            @include('ecom-admin.partials.icon', ['name' => 'tag'])
            <h3>{{ $total ? 'No promotions here' : 'No promotions yet' }}</h3>
            <p class="ea-muted">Create a promotion for a category, a brand or a few products.</p>
            <a href="{{ route('ecom.admin.promotions.create') }}" class="ea-btn ea-btn-dark">@include('ecom-admin.partials.icon', ['name' => 'plus']) New promotion</a>
        </div>
    @else
        <div class="ea-promos">
            @foreach ($promotions as $p)
                @php
                    $status = $p->status();
                    $tone = ['Running' => 'green', 'Scheduled' => 'blue', 'Ended' => 'navy', 'Off' => 'gold'][$status] ?? 'navy';
                    $scope = match ($p->target) {
                        'category' => 'Category: '.($p->category ? \App\Support\Store\StoreCatalog::displayName((string) $p->category->name) : '—'),
                        'brand' => 'Brand: '.$p->brand,
                        default => $p->items_count.' selected '.\Illuminate\Support\Str::plural('product', $p->items_count),
                    };
                @endphp
                <article @class(['ea-card', 'ea-promo', 'ea-reveal', 'is-off' => $status !== 'Running']) style="--d: {{ min($loop->index, 10) * 0.03 }}s">
                    <div class="ea-promo-top">
                        <span class="ea-pill ea-pill-{{ $tone }}">{{ $status }}</span>
                        @if ($p->badge())<span class="ea-promo-badge">{{ $p->badge() }}</span>@endif
                    </div>
                    <h3>{{ $p->title }}</h3>
                    @if ($p->subtitle)<p class="ea-muted ea-small">{{ $p->subtitle }}</p>@endif
                    <dl class="ea-promo-dl">
                        <div><dt>Covers</dt><dd>{{ $scope }}</dd></div>
                        <div><dt>Products on store</dt><dd>{{ number_format($p->product_count) }}</dd></div>
                        <div><dt>Dates</dt><dd>{{ $p->starts_on ? $p->starts_on->format('M j, Y') : 'Now' }} – {{ $p->ends_on ? $p->ends_on->format('M j, Y') : 'No end' }}</dd></div>
                        <div><dt>Discount</dt><dd>{{ $p->hasDiscount() ? $p->badge() : 'None (showcase)' }}</dd></div>
                    </dl>
                    <div class="ea-promo-actions">
                        <a href="{{ route('ecom.admin.promotions.edit', $p->id) }}" class="ea-btn ea-btn-sm ea-btn-dark">@include('ecom-admin.partials.icon', ['name' => 'edit']) Edit</a>
                        <form method="POST" action="{{ route('ecom.admin.promotions.toggle', $p->id) }}">
                            @csrf
                            <button class="ea-btn ea-btn-sm {{ $p->is_active ? 'ea-btn-ghost' : 'ea-btn-green' }}" type="submit">{{ $p->is_active ? 'Turn off' : 'Turn on' }}</button>
                        </form>
                        <form method="POST" action="{{ route('ecom.admin.promotions.delete', $p->id) }}" class="ea-ml-auto">
                            @csrf
                            <button class="ea-btn ea-btn-sm ea-btn-ghost ea-danger" type="submit" data-confirm="Delete the promotion “{{ $p->title }}”?" aria-label="Delete">@include('ecom-admin.partials.icon', ['name' => 'trash'])</button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
@endsection
