@php
    $state = $status['state'] ?? 'clocked_out';
    $stateLabel = match ($state) {
        'clocked_in' => 'Working',
        'on_break' => 'On break',
        default => 'Not clocked in',
    };
    $stateClass = match ($state) {
        'clocked_in' => 'is-working',
        'on_break' => 'is-break',
        default => 'is-out',
    };
    $clockInLabel = ! empty($status['clock_in_at'])
        ? \Illuminate\Support\Carbon::parse($status['clock_in_at'])->timezone(config('app.timezone'))->format('g:i A')
        : null;
@endphp

<div
    class="home-att-strip {{ $stateClass }}"
    wire:poll.30s
    aria-label="Time Clock"
    x-data
>
    <div class="home-att-strip__left">
        <div class="home-att-strip__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="9"/>
                <path d="M12 7v5l3 2"/>
            </svg>
        </div>
        <div class="home-att-strip__copy">
            <span class="home-att-strip__title">Time Clock</span>
            <span class="home-att-strip__state">{{ $stateLabel }}@if ($clockInLabel) · in {{ $clockInLabel }}@endif</span>
        </div>
    </div>

    <div class="home-att-strip__timers">
        <div class="home-att-strip__timer">
            <span class="home-att-strip__timer-lbl">Worked</span>
            <span class="home-att-strip__timer-val tabular-nums">{{ $status['worked_label'] }}</span>
        </div>
        <div class="home-att-strip__timer">
            <span class="home-att-strip__timer-lbl">Break</span>
            <span class="home-att-strip__timer-val tabular-nums">{{ $status['break_label'] }}</span>
        </div>
    </div>

    <div class="home-att-strip__actions">
        @if ($flash !== '')
            <span class="home-att-strip__flash" role="status">{{ $flash }}</span>
        @endif

        @if ($canEdit && $state === 'clocked_out')
            <button
                type="button"
                class="home-att-strip__btn home-att-strip__btn--in"
                wire:loading.attr="disabled"
                x-on:click="window.posAttendanceGeo($wire, 'clockIn')"
            >
                Clock In
            </button>
        @endif
        @if ($canEdit && $state === 'clocked_in')
            <button type="button" class="home-att-strip__btn home-att-strip__btn--break" wire:click="startBreak" wire:loading.attr="disabled">
                Start Break
            </button>
            <button
                type="button"
                class="home-att-strip__btn home-att-strip__btn--out"
                wire:loading.attr="disabled"
                x-on:click="window.posAttendanceGeo($wire, 'clockOut')"
            >
                Clock Out
            </button>
        @endif
        @if ($canEdit && $state === 'on_break')
            <button type="button" class="home-att-strip__btn home-att-strip__btn--resume" wire:click="endBreak" wire:loading.attr="disabled">
                End Break
            </button>
            <button
                type="button"
                class="home-att-strip__btn home-att-strip__btn--out"
                wire:loading.attr="disabled"
                x-on:click="window.posAttendanceGeo($wire, 'clockOut')"
            >
                Clock Out
            </button>
        @endif
    </div>
</div>

@script
<script>
    window.posAttendanceGeo = window.posAttendanceGeo || function (wire, method) {
        const call = (lat, lng) => { if (typeof wire[method] === 'function') wire[method](lat, lng); };
        if (!navigator.geolocation) { call(null, null); return; }
        navigator.geolocation.getCurrentPosition(
            (pos) => call(pos.coords.latitude, pos.coords.longitude),
            () => call(null, null),
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
        );
    };
</script>
@endscript
