@extends('ecom-admin.layouts.app')

@section('title', 'Messages')

@section('actions')
    @if ($unread > 0)
        <form method="POST" action="{{ route('ecom.admin.messages.readall') }}">
            @csrf
            <button class="ea-btn ea-btn-ghost" type="submit">@include('ecom-admin.partials.icon', ['name' => 'check']) <span class="ea-hide-sm">Mark all read</span></button>
        </form>
    @endif
@endsection

@section('content')
    <p class="ea-intro">Messages customers send from the store's <b>Contact us</b> page.</p>

    <div class="ea-toolbar ea-toolbar-split">
        <div class="ea-seg">
            <a href="{{ route('ecom.admin.messages', array_filter(['q' => $q ?: null])) }}" @class(['is-on' => $filter === 'unread'])>Unread <b>{{ $unread }}</b></a>
            <a href="{{ route('ecom.admin.messages', array_filter(['show' => 'all', 'q' => $q ?: null])) }}" @class(['is-on' => $filter === 'all'])>All <b>{{ $total }}</b></a>
        </div>
        <form method="GET" action="{{ route('ecom.admin.messages') }}" class="ea-search ea-grow">
            @if ($filter === 'all')<input type="hidden" name="show" value="all">@endif
            @include('ecom-admin.partials.icon', ['name' => 'search'])
            <input type="search" name="q" value="{{ $q }}" class="ea-input" placeholder="Search name, email, phone, message" aria-label="Search messages">
        </form>
    </div>

    @if ($messages->isEmpty())
        <div class="ea-card ea-empty-card">
            @include('ecom-admin.partials.icon', ['name' => 'mail'])
            <h3>{{ $filter === 'unread' ? 'All caught up' : 'No messages' }}</h3>
            <p class="ea-muted">{{ $filter === 'unread' ? 'There are no unread messages.' : 'Messages from the contact form show here.' }}</p>
        </div>
    @else
        <div class="ea-msgs">
            @foreach ($messages as $m)
                <article @class(['ea-card', 'ea-mcard', 'ea-reveal', 'is-unread' => ! $m->read_at]) style="--d: {{ min($loop->index, 10) * 0.03 }}s">
                    <header class="ea-mcard-head">
                        <span class="ea-avatar">{{ mb_strtoupper(mb_substr((string) $m->name, 0, 1)) ?: '?' }}</span>
                        <span class="ea-cell-2 ea-grow">
                            <strong>{{ $m->name }} @if (! $m->read_at)<span class="ea-pill ea-pill-red">New</span>@endif</strong>
                            <small>
                                <a href="mailto:{{ $m->email }}" class="ea-link">{{ $m->email }}</a>
                                @if ($m->phone) · <a href="tel:{{ preg_replace('/[^\d+]/', '', $m->phone) }}" class="ea-link">{{ $m->phone }}</a>@endif
                            </small>
                        </span>
                        <time class="ea-muted ea-small" datetime="{{ $m->created_at?->toIso8601String() }}" title="{{ $m->created_at?->format('M j, Y g:i A') }}">{{ $m->created_at?->diffForHumans() }}</time>
                    </header>
                    <p class="ea-mcard-body">{{ $m->message }}</p>
                    <footer class="ea-mcard-foot">
                        <a href="mailto:{{ $m->email }}?subject={{ rawurlencode('Re: your message') }}" class="ea-btn ea-btn-sm ea-btn-dark">@include('ecom-admin.partials.icon', ['name' => 'mail']) Reply</a>
                        <form method="POST" action="{{ route('ecom.admin.messages.read', $m->id) }}">
                            @csrf
                            @if ($m->read_at)<input type="hidden" name="unread" value="1">@endif
                            <button class="ea-btn ea-btn-sm ea-btn-ghost" type="submit">{{ $m->read_at ? 'Mark unread' : 'Mark read' }}</button>
                        </form>
                        <form method="POST" action="{{ route('ecom.admin.messages.delete', $m->id) }}" class="ea-ml-auto">
                            @csrf
                            <button class="ea-btn ea-btn-sm ea-btn-ghost ea-danger" type="submit" data-confirm="Delete this message from {{ $m->name }}?" aria-label="Delete">@include('ecom-admin.partials.icon', ['name' => 'trash'])</button>
                        </form>
                    </footer>
                </article>
            @endforeach
        </div>
        @include('ecom-admin.partials.pagination', ['paginator' => $messages])
    @endif
@endsection
