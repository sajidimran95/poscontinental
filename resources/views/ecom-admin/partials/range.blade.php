{{-- Date range picker: presets + custom from/to. Needs $filters (range, from, to) and $action. --}}
<form method="GET" action="{{ $action }}" class="ea-range">
    @foreach (($keep ?? []) as $k => $v)
        @if ($v !== '' && $v !== null)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
    @endforeach
    <div class="ea-seg" role="group" aria-label="Date range">
        @foreach (($presets ?? ['today' => 'Today', '7d' => '7 days', '30d' => '30 days', 'month' => 'This month', 'year' => 'This year']) as $key => $label)
            <a href="{{ $action }}?{{ http_build_query(array_filter(($keep ?? []) + ['range' => $key], fn ($v) => $v !== '' && $v !== null)) }}" @class(['is-on' => ($filters['range'] ?? '') === $key])>{{ $label }}</a>
        @endforeach
    </div>
    <div class="ea-range-custom">
        <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" aria-label="From date" class="ea-input">
        <span>–</span>
        <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" aria-label="To date" class="ea-input">
        <button class="ea-btn ea-btn-dark" type="submit">Apply</button>
    </div>
</form>
