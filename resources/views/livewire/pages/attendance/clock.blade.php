<?php

use App\Services\AttendanceService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app'), Title('Time Clock')] class extends Component
{
    public string $flash = '';

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function with(): array
    {
        $status = app(AttendanceService::class)->status(auth()->user());

        return [
            'status' => $status,
            'userName' => auth()->user()->name,
            'canReport' => auth()->user()->isAdmin() || auth()->user()->canAccessFeature('attendance.report', 'view'),
            'nowLabel' => now()->timezone(config('app.timezone'))->format('l, M j · g:i A'),
        ];
    }

    public function clockIn(?float $latitude = null, ?float $longitude = null): void
    {
        try {
            app(AttendanceService::class)->clockIn(auth()->user(), null, $latitude, $longitude);
            $this->flash = 'Clocked in.';
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->flash = collect($e->errors())->flatten()->first() ?: 'Unable to clock in.';
        }
    }

    public function startBreak(): void
    {
        try {
            app(AttendanceService::class)->startBreak(auth()->user());
            $this->flash = 'Break started.';
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->flash = collect($e->errors())->flatten()->first() ?: 'Unable to start break.';
        }
    }

    public function endBreak(): void
    {
        try {
            app(AttendanceService::class)->endBreak(auth()->user());
            $this->flash = 'Break ended.';
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->flash = collect($e->errors())->flatten()->first() ?: 'Unable to end break.';
        }
    }

    public function clockOut(?float $latitude = null, ?float $longitude = null): void
    {
        try {
            app(AttendanceService::class)->clockOut(auth()->user(), null, $latitude, $longitude);
            $this->flash = 'Clocked out.';
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->flash = collect($e->errors())->flatten()->first() ?: 'Unable to clock out.';
        }
    }
}; ?>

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
    $clockInLabel = $status['clock_in_at']
        ? \Illuminate\Support\Carbon::parse($status['clock_in_at'])->timezone(config('app.timezone'))->format('g:i A')
        : null;
    $clockInAddress = $status['clock_in_address'] ?? null;
@endphp

<div class="tc-page" x-data>
    <div class="tc-shell">
        <header class="tc-head">
            <div>
                <p class="tc-eyebrow">Attendance</p>
                <h1 class="tc-title">Time Clock</h1>
                <p class="tc-sub">{{ $userName }} · {{ $nowLabel }}</p>
            </div>
            @if ($canReport)
                <a href="{{ route('attendance.report') }}" wire:navigate class="tc-report-link">Attendance Report</a>
            @endif
        </header>

        @if ($flash !== '')
            <div class="tc-flash" role="status">{{ $flash }}</div>
        @endif

        <div class="tc-card {{ $stateClass }}" wire:poll.30s>
            <div class="tc-card-top">
                <div class="tc-identity">
                    <div class="tc-icon" aria-hidden="true">
                        @if ($state === 'clocked_in')
                            <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/></svg>
                        @elseif ($state === 'on_break')
                            <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 8h1a4 4 0 010 8h-1"/><path d="M3 8h14v9a4 4 0 01-4 4H7a4 4 0 01-4-4V8z"/><path d="M6 2v2M10 2v2M14 2v2"/></svg>
                        @else
                            <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="3.5"/><path d="M5 20a7 7 0 0114 0"/><path d="M19 4l1.5 1.5M19 4l-1.5 1.5M19 4v3"/></svg>
                        @endif
                    </div>
                    <div>
                        <p class="tc-state">{{ $stateLabel }}</p>
                        <p class="tc-meta">
                            @if ($clockInLabel)
                                Clocked in at <strong>{{ $clockInLabel }}</strong>
                            @else
                                Ready when you are — tap Clock In to start
                            @endif
                        </p>
                        @if ($clockInAddress)
                            <p class="tc-loc" title="{{ $clockInAddress }}">{{ $clockInAddress }}</p>
                        @endif
                    </div>
                </div>
                <span class="tc-pill tc-pill--{{ $state }}">{{ $stateLabel }}</span>
            </div>

            <div class="tc-timers">
                <div class="tc-timer">
                    <span class="tc-timer-lbl">Worked</span>
                    <span class="tc-timer-val tabular-nums">{{ $status['worked_label'] }}</span>
                </div>
                <div class="tc-timer">
                    <span class="tc-timer-lbl">Break</span>
                    <span class="tc-timer-val tabular-nums">{{ $status['break_label'] }}</span>
                </div>
            </div>

            <div class="tc-actions">
                @if ($state === 'clocked_out')
                    <button
                        type="button"
                        class="tc-btn tc-btn--in"
                        wire:loading.attr="disabled"
                        x-on:click="window.posAttendanceGeo($wire, 'clockIn')"
                    >
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/></svg>
                        Clock In
                    </button>
                @endif
                @if ($state === 'clocked_in')
                    <button type="button" class="tc-btn tc-btn--break" wire:click="startBreak" wire:loading.attr="disabled">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 8h1a4 4 0 010 8h-1"/><path d="M3 8h14v9a4 4 0 01-4 4H7a4 4 0 01-4-4V8z"/></svg>
                        Start Break
                    </button>
                    <button
                        type="button"
                        class="tc-btn tc-btn--out"
                        wire:loading.attr="disabled"
                        x-on:click="window.posAttendanceGeo($wire, 'clockOut')"
                    >
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
                        Clock Out
                    </button>
                @endif
                @if ($state === 'on_break')
                    <button type="button" class="tc-btn tc-btn--resume" wire:click="endBreak" wire:loading.attr="disabled">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4l14 8-14 8V4z"/></svg>
                        End Break
                    </button>
                    <button
                        type="button"
                        class="tc-btn tc-btn--out"
                        wire:loading.attr="disabled"
                        x-on:click="window.posAttendanceGeo($wire, 'clockOut')"
                    >
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
                        Clock Out
                    </button>
                @endif
            </div>
        </div>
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

@assets
<style>
.tc-page{
  min-height:100%;
  display:flex;
  align-items:flex-start;
  justify-content:center;
  padding:1.5rem 1rem 2.5rem;
  background:
    radial-gradient(900px 420px at 12% -10%, rgba(59,130,246,.12), transparent 55%),
    radial-gradient(700px 360px at 95% 0%, rgba(16,185,129,.10), transparent 50%),
    linear-gradient(180deg, #eef2f7 0%, #e8edf3 100%);
  box-sizing:border-box;
}
.tc-shell{width:100%;max-width:640px}
.tc-head{display:flex;align-items:flex-end;justify-content:space-between;gap:1rem;margin-bottom:1rem}
.tc-eyebrow{margin:0;font-size:.72rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#64748b}
.tc-title{margin:.15rem 0 0;font-size:1.65rem;font-weight:800;color:#0f172a;letter-spacing:-.02em}
.tc-sub{margin:.3rem 0 0;font-size:.875rem;color:#64748b}
.tc-report-link{
  flex-shrink:0;font-size:.85rem;font-weight:650;color:#1e3a5f;text-decoration:none;
  padding:.4rem .75rem;border-radius:999px;background:rgba(255,255,255,.7);border:1px solid #dbe3ee;
}
.tc-report-link:hover{background:#fff;color:#0f172a}
.tc-flash{
  margin-bottom:.85rem;padding:.65rem .9rem;border-radius:10px;font-size:.9rem;font-weight:600;
  background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;
}
.tc-card{
  background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:1.35rem 1.4rem 1.25rem;
  box-shadow:0 10px 28px rgba(15,23,42,.06), 0 1px 0 rgba(255,255,255,.8) inset;
  transition:border-color .2s ease, background .2s ease;
}
.tc-card.is-working{border-color:#bbf7d0;background:linear-gradient(180deg,#f0fdf4 0%,#fff 52%)}
.tc-card.is-break{border-color:#fde68a;background:linear-gradient(180deg,#fffbeb 0%,#fff 52%)}
.tc-card.is-out{border-color:#e2e8f0}
.tc-card-top{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;margin-bottom:1.15rem}
.tc-identity{display:flex;align-items:center;gap:.9rem;min-width:0}
.tc-icon{
  width:3.25rem;height:3.25rem;border-radius:14px;display:inline-flex;align-items:center;justify-content:center;
  background:#eef6fd;color:#1e4d8c;flex-shrink:0;
  box-shadow:0 4px 12px rgba(30,77,140,.12);
}
.tc-card.is-working .tc-icon{background:#ecfdf5;color:#059669;box-shadow:0 4px 12px rgba(5,150,105,.14)}
.tc-card.is-break .tc-icon{background:#fff7ed;color:#c2410c;box-shadow:0 4px 12px rgba(194,65,12,.12)}
.tc-state{margin:0;font-size:1.2rem;font-weight:750;color:#0f172a}
.tc-meta{margin:.25rem 0 0;font-size:.875rem;color:#64748b;line-height:1.35}
.tc-meta strong{color:#0f172a;font-weight:700}
.tc-loc{margin:.35rem 0 0;font-size:.78rem;color:#475569;line-height:1.35;max-width:28rem;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.tc-pill{
  display:inline-flex;align-items:center;padding:.28rem .7rem;border-radius:999px;
  font-size:.75rem;font-weight:700;white-space:nowrap;flex-shrink:0;
}
.tc-pill--clocked_out{background:#f1f5f9;color:#475569}
.tc-pill--clocked_in{background:#dcfce7;color:#166534}
.tc-pill--on_break{background:#fef3c7;color:#92400e}
.tc-timers{display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-bottom:1.15rem}
.tc-timer{
  padding:.95rem 1rem;border-radius:14px;background:rgba(248,250,252,.95);
  border:1px solid #e8eef5;
}
.tc-card.is-working .tc-timer{background:rgba(255,255,255,.72);border-color:#d1fae5}
.tc-card.is-break .tc-timer{background:rgba(255,255,255,.72);border-color:#fde68a}
.tc-timer-lbl{display:block;font-size:.72rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#64748b;margin-bottom:.35rem}
.tc-timer-val{display:block;font-size:1.85rem;font-weight:800;color:#0f172a;letter-spacing:.02em;line-height:1.1}
.tc-actions{display:flex;flex-wrap:wrap;gap:.65rem}
.tc-btn{
  display:inline-flex;align-items:center;justify-content:center;gap:.45rem;
  min-height:2.75rem;padding:.65rem 1.15rem;border-radius:12px;border:1px solid transparent;
  font-size:.95rem;font-weight:700;cursor:pointer;flex:1 1 10rem;
  transition:transform .12s ease, box-shadow .12s ease, background .12s ease;
}
.tc-btn:hover{transform:translateY(-1px)}
.tc-btn:disabled{opacity:.65;cursor:wait;transform:none}
.tc-btn--in{background:#059669;color:#fff;box-shadow:0 6px 16px rgba(5,150,105,.28)}
.tc-btn--in:hover{background:#047857}
.tc-btn--break{background:#fff;border-color:#fcd34d;color:#92400e;box-shadow:0 2px 8px rgba(245,158,11,.12)}
.tc-btn--break:hover{background:#fffbeb}
.tc-btn--resume{background:#3b82f6;color:#fff;box-shadow:0 6px 16px rgba(59,130,246,.25)}
.tc-btn--resume:hover{background:#2563eb}
.tc-btn--out{background:#fff;border-color:#fecaca;color:#b91c1c;box-shadow:0 2px 8px rgba(185,28,28,.08)}
.tc-btn--out:hover{background:#fef2f2}
@media (max-width:520px){
  .tc-head{flex-direction:column;align-items:flex-start}
  .tc-timers{grid-template-columns:1fr}
  .tc-timer-val{font-size:1.6rem}
  .tc-card-top{flex-direction:column}
}
</style>
@endassets
