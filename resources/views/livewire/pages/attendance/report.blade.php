<?php

use App\Models\EmployeeAttendance;
use App\Models\User;
use App\Services\AttendanceService;
use App\Support\AttendanceGeo;
use App\Support\ExcelCsv;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app'), Title('Time Clock Report')] class extends Component
{
    #[Url]
    public string $dateFrom = '';

    #[Url]
    public string $dateTo = '';

    #[Url]
    public string $userId = '';

    public string $tab = 'list'; // list | monthly

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin() || auth()->user()?->canAccessFeature('attendance.report', 'view'), 403);
        if ($this->dateFrom === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->dateFrom)) {
            $this->dateFrom = now()->startOfMonth()->toDateString();
        }
        if ($this->dateTo === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->dateTo)) {
            $this->dateTo = now()->endOfMonth()->toDateString();
        }
    }

    public function thisMonth(): void
    {
        $this->dateFrom = now()->startOfMonth()->toDateString();
        $this->dateTo = now()->endOfMonth()->toDateString();
    }

    public function lastMonth(): void
    {
        $this->dateFrom = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $this->dateTo = now()->subMonthNoOverflow()->endOfMonth()->toDateString();
    }

    public function goClock(): mixed
    {
        return $this->redirect(route('attendance.clock'), navigate: true);
    }

    public function downloadExcel()
    {
        $data = $this->buildReport();
        $headers = [
            'Employee',
            'Date',
            'Clock In',
            'Clock In Address',
            'Clock Out',
            'Clock Out Address',
            'Break',
            'Worked',
            'Status',
            'Late (HH:MM)',
            'Late?',
        ];
        $rows = [];
        foreach ($data['details'] as $row) {
            $rows[] = [
                $row['name'],
                $row['date_ymd'],
                $row['in'],
                $row['in_address'] ?: '',
                $row['out'] === '—' ? '' : $row['out'],
                $row['out_address'] ?: '',
                $row['break'],
                $row['worked'],
                $row['status_label'],
                $row['is_late'] ? $row['late_hm'] : '0:00',
                $row['is_late'] ? 'Late' : 'On time',
            ];
        }

        return ExcelCsv::download(
            'attendance-'.$this->dateFrom.'_to_'.$this->dateTo.'.xlsx',
            $headers,
            $rows,
            'Attendance'
        );
    }

    public function downloadMonthlyExcel()
    {
        $data = $this->buildReport();
        $headers = [
            'Employee',
            'Days present',
            'Clock entries',
            'Total worked',
            'Total break',
            'Late days',
            'Late (HH:MM)',
        ];
        $rows = [];
        foreach ($data['monthly'] as $row) {
            $rows[] = [
                $row['name'],
                $row['days'],
                $row['entries'],
                $row['worked'],
                $row['breaks'],
                $row['late_count'],
                $row['late_hm'],
            ];
        }

        return ExcelCsv::download(
            'attendance-summary-'.$this->dateFrom.'_to_'.$this->dateTo.'.xlsx',
            $headers,
            $rows,
            'Monthly'
        );
    }

    public function with(): array
    {
        return $this->buildReport();
    }

    /** @return array<string, mixed> */
    protected function buildReport(): array
    {
        $user = auth()->user();
        $companyId = (int) $user->company_id;
        $svc = app(AttendanceService::class);
        $canAll = $user->isAdmin() || $user->canAccessFeature('attendance.report', 'edit');
        $tz = config('app.timezone');

        $start = Carbon::parse($this->dateFrom, $tz)->startOfDay();
        $end = Carbon::parse($this->dateTo, $tz)->endOfDay();
        if ($start->gt($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        $query = EmployeeAttendance::query()
            ->with(['user:id,name', 'breaks'])
            ->where('company_id', $companyId)
            ->whereBetween('clock_in_at', [$start, $end])
            ->orderByDesc('clock_in_at');

        if (! $canAll) {
            $query->where('user_id', $user->id);
        } elseif ($this->userId !== '' && ctype_digit($this->userId)) {
            $query->where('user_id', (int) $this->userId);
        }

        $rows = $query->get();

        $monthly = $rows->groupBy('user_id')->map(function ($entries, $uid) use ($svc) {
            $name = $entries->first()?->user?->name ?: ('User #'.$uid);
            $days = $entries->map(fn ($e) => optional($e->clock_in_at)?->toDateString())->unique()->count();
            $worked = (int) $entries->sum(fn ($e) => $e->workedSeconds());
            $breaks = (int) $entries->sum(fn ($e) => $e->totalBreakSeconds());
            // Late days = unique calendar dates (not each clock-in). Per day use earliest clock-in only.
            $lateDates = [];
            $lateMinutes = 0;
            $firstByDate = $entries
                ->filter(fn ($e) => $e->clock_in_at)
                ->sortBy('clock_in_at')
                ->groupBy(fn ($e) => $e->clock_in_at->toDateString());
            foreach ($firstByDate as $date => $dayEntries) {
                $first = $dayEntries->first();
                $lm = $svc->lateMinutes($first);
                if ($lm > 0) {
                    $lateDates[$date] = true;
                    $lateMinutes += $lm;
                }
            }
            $lateCount = count($lateDates);

            return [
                'user_id' => (int) $uid,
                'name' => $name,
                'days' => $days,
                'entries' => $entries->count(),
                'worked' => EmployeeAttendance::formatDuration($worked),
                'breaks' => EmployeeAttendance::formatDuration($breaks),
                'late_count' => $lateCount,
                'late_minutes' => $lateMinutes,
                'late_hm' => EmployeeAttendance::formatLateHhMm($lateMinutes),
            ];
        })->sortBy('name')->values();

        $details = $rows->map(function (EmployeeAttendance $e) use ($svc, $tz) {
            $late = $svc->lateMinutes($e);
            $inAt = $e->clock_in_at?->timezone($tz);
            $outAt = $e->clock_out_at?->timezone($tz);
            $statusLabel = match ($e->status) {
                'clocked_in' => 'Working',
                'on_break' => 'On Break',
                'clocked_out' => 'Clocked Out',
                default => (string) $e->status,
            };

            $breakParts = [];
            foreach ($e->breaks as $b) {
                if (! $b->break_start_at) {
                    continue;
                }
                $bs = $b->break_start_at->timezone($tz)->format('g:i A');
                $be = $b->break_end_at
                    ? $b->break_end_at->timezone($tz)->format('g:i A')
                    : '…';
                $breakParts[] = $bs.' – '.$be;
            }

            $lateHm = EmployeeAttendance::formatLateHhMm($late);
            $lateLabel = $late > 0 ? 'Late · '.$lateHm : 'On time';

            $inAddress = $e->clock_in_address
                ?: (($e->clock_in_latitude !== null && $e->clock_in_longitude !== null)
                    ? AttendanceGeo::coordsLabel((float) $e->clock_in_latitude, (float) $e->clock_in_longitude)
                    : null);
            $outAddress = $e->clock_out_address
                ?: (($e->clock_out_latitude !== null && $e->clock_out_longitude !== null)
                    ? AttendanceGeo::coordsLabel((float) $e->clock_out_latitude, (float) $e->clock_out_longitude)
                    : null);

            return [
                'id' => $e->id,
                'user_id' => (int) $e->user_id,
                'name' => $e->user?->name ?: '—',
                'date' => $inAt?->format('D, M j, Y') ?: '—',
                'date_ymd' => $inAt?->format('Y-m-d') ?: '',
                'in' => $inAt?->format('m/d/Y g:i:s A') ?: '—',
                'in_time' => $inAt?->format('g:i:s A') ?: '—',
                'in_address' => $inAddress,
                'in_maps' => AttendanceGeo::mapsUrl(
                    $e->clock_in_latitude !== null ? (float) $e->clock_in_latitude : null,
                    $e->clock_in_longitude !== null ? (float) $e->clock_in_longitude : null
                ),
                'out' => $outAt?->format('m/d/Y g:i:s A') ?: '—',
                'out_time' => $outAt?->format('g:i:s A') ?: '—',
                'out_address' => $outAddress,
                'out_maps' => AttendanceGeo::mapsUrl(
                    $e->clock_out_latitude !== null ? (float) $e->clock_out_latitude : null,
                    $e->clock_out_longitude !== null ? (float) $e->clock_out_longitude : null
                ),
                'worked' => EmployeeAttendance::formatDuration($e->workedSeconds()),
                'break' => EmployeeAttendance::formatDuration($e->totalBreakSeconds()),
                'break_parts' => $breakParts,
                'status' => $e->status,
                'status_label' => $statusLabel,
                'late' => $late,
                'late_hm' => $lateHm,
                'late_label' => $lateLabel,
                'is_late' => $late > 0,
            ];
        });

        $employees = $canAll
            ? User::query()->where('company_id', $companyId)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : collect();

        $colors = [];
        $palette = ['#2563EB', '#059669', '#D97706', '#DC2626', '#7C3AED', '#DB2777', '#0891B2', '#EA580C'];
        $colorUsers = $canAll ? $employees : collect([(object) ['id' => $user->id]]);
        foreach ($colorUsers as $i => $emp) {
            $colors[(int) $emp->id] = $palette[$i % count($palette)];
        }
        foreach ($rows->pluck('user_id')->unique()->values() as $i => $uid) {
            $colors[(int) $uid] ??= $palette[$i % count($palette)];
        }

        return [
            'monthly' => $monthly,
            'details' => $details,
            'employees' => $employees,
            'canAll' => $canAll,
            'expectedStart' => $svc->expectedStart(),
            'grace' => $svc->lateGraceMinutes(),
            'periodLabel' => $start->format('n/j/Y').' – '.$end->format('n/j/Y'),
            'colors' => $colors,
            'totalEntries' => $details->count(),
            'totalLate' => $details->where('is_late', true)->count(),
        ];
    }
}; ?>

<div class="desk-page att-report-page">
    <div class="desk-main desk-main-rail-layout att-report-main">
        <x-action-bar title="Time Clock Report">
            <x-slot:menu>
                <x-action-item label="This Month" wire:click="thisMonth" />
                <x-action-item label="Last Month" wire:click="lastMonth" sep />
                <x-action-item label="Download Excel (list)" wire:click="downloadExcel" sep />
                <x-action-item label="Download Excel (monthly)" wire:click="downloadMonthlyExcel" />
                <x-action-item label="Time Clock" sep wire:click="goClock" />
            </x-slot:menu>
        </x-action-bar>

        <div class="desk-main-body att-report-body">
        <div class="att-report-hero">
            <div>
                <h1 class="att-report-title">Time Clock Report</h1>
                <p class="att-report-sub">
                    {{ $canAll ? 'All employees' : 'My attendance' }}
                    · {{ $periodLabel }}
                    · Expected start {{ \Illuminate\Support\Carbon::createFromFormat('H:i', $expectedStart)->format('g:i A') }}
                    @if ($grace > 0) ({{ $grace }} min grace) @endif
                </p>
            </div>
            <div class="att-report-kpis">
                <div class="att-kpi"><span class="att-kpi-n">{{ $totalEntries }}</span><span class="att-kpi-l">Entries</span></div>
                <div class="att-kpi"><span class="att-kpi-n">{{ $monthly->count() }}</span><span class="att-kpi-l">People</span></div>
                <div class="att-kpi att-kpi--warn"><span class="att-kpi-n">{{ $totalLate }}</span><span class="att-kpi-l">Late</span></div>
            </div>
        </div>

        <div class="att-report-filters">
            <div class="att-filter">
                <label for="att-from">From</label>
                <input id="att-from" type="date" wire:model.live="dateFrom" class="so-input" />
            </div>
            <div class="att-filter">
                <label for="att-to">To</label>
                <input id="att-to" type="date" wire:model.live="dateTo" class="so-input" />
            </div>
            @if ($canAll)
                <div class="att-filter att-filter--grow">
                    <label for="att-user">Employee</label>
                    <select id="att-user" wire:model.live="userId" class="so-input">
                        <option value="">All employees</option>
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="att-filter att-filter-actions">
                <button type="button" wire:click="thisMonth" class="desk-btn desk-btn-sm">This month</button>
                <button type="button" wire:click="lastMonth" class="desk-btn desk-btn-sm">Last month</button>
                <button type="button" wire:click="downloadExcel" class="desk-btn desk-btn-sm desk-btn-primary" wire:loading.attr="disabled">Excel</button>
            </div>
        </div>

        @if ($canAll && $employees->isNotEmpty())
            <div class="att-legend">
                <span class="att-legend-title">Team</span>
                @foreach ($employees as $emp)
                    <span class="att-legend-item">
                        <span class="att-dot" style="background:{{ $colors[$emp->id] ?? '#64748b' }}"></span>
                        {{ $emp->name }}
                    </span>
                @endforeach
            </div>
        @endif

        <div class="att-tabs">
            <button type="button" wire:click="$set('tab','list')" @class(['att-tab', 'is-active' => $tab === 'list'])>List (Clock In / Out)</button>
            <button type="button" wire:click="$set('tab','monthly')" @class(['att-tab', 'is-active' => $tab === 'monthly'])>Monthly summary</button>
        </div>

        @if ($tab === 'list')
            <div class="att-card">
                <div class="att-card-head">
                    <h2>Clock entries</h2>
                    <button type="button" class="desk-btn desk-btn-sm desk-btn-primary" wire:click="downloadExcel" wire:loading.attr="disabled">Download Excel</button>
                </div>
                <div class="att-table-wrap">
                    <table class="att-table">
                        <thead>
                            <tr>
                                @if ($canAll)<th style="width:2rem"></th><th>Employee</th>@endif
                                <th>Clock In</th>
                                <th>In location</th>
                                <th>Clock Out</th>
                                <th>Out location</th>
                                <th>Break</th>
                                <th>Worked</th>
                                <th>Status</th>
                                <th>Late</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($details as $row)
                                <tr @class(['att-row-late' => $row['is_late']])>
                                    @if ($canAll)
                                        <td class="att-dot-cell"><span class="att-dot" style="background:{{ $colors[$row['user_id']] ?? '#64748b' }}"></span></td>
                                        <td class="att-emp">{{ $row['name'] }}</td>
                                    @endif
                                    <td class="att-clock-cell">
                                        <div class="att-time tabular-nums">{{ $row['in_time'] }}</div>
                                        <div class="att-when">{{ $row['date'] }}</div>
                                    </td>
                                    <td class="att-loc-cell">
                                        @if ($row['in_address'])
                                            @if ($row['in_maps'])
                                                <a href="{{ $row['in_maps'] }}" target="_blank" rel="noopener" class="att-loc-link" title="{{ $row['in_address'] }}">{{ $row['in_address'] }}</a>
                                            @else
                                                <span class="att-loc" title="{{ $row['in_address'] }}">{{ $row['in_address'] }}</span>
                                            @endif
                                        @else
                                            <span class="att-loc-empty">—</span>
                                        @endif
                                    </td>
                                    <td class="att-clock-cell">
                                        @if ($row['out'] === '—')
                                            <div class="att-time att-open">Still open</div>
                                        @else
                                            <div class="att-time tabular-nums">{{ $row['out_time'] }}</div>
                                            <div class="att-when">{{ $row['date'] }}</div>
                                        @endif
                                    </td>
                                    <td class="att-loc-cell">
                                        @if ($row['out_address'])
                                            @if ($row['out_maps'])
                                                <a href="{{ $row['out_maps'] }}" target="_blank" rel="noopener" class="att-loc-link" title="{{ $row['out_address'] }}">{{ $row['out_address'] }}</a>
                                            @else
                                                <span class="att-loc" title="{{ $row['out_address'] }}">{{ $row['out_address'] }}</span>
                                            @endif
                                        @else
                                            <span class="att-loc-empty">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="tabular-nums">{{ $row['break'] }}</div>
                                        @if (! empty($row['break_parts']))
                                            <div class="att-break-sub">{{ implode(' · ', $row['break_parts']) }}</div>
                                        @endif
                                    </td>
                                    <td class="tabular-nums att-worked">{{ $row['worked'] }}</td>
                                    <td>
                                        <span @class([
                                            'att-status',
                                            'att-status--in' => $row['status'] === 'clocked_in',
                                            'att-status--break' => $row['status'] === 'on_break',
                                            'att-status--out' => $row['status'] === 'clocked_out',
                                        ])><span class="att-status-dot"></span>{{ $row['status_label'] }}</span>
                                    </td>
                                    <td>
                                        @if ($row['is_late'])
                                            <span class="att-late tabular-nums">{{ $row['late_hm'] }}</span>
                                        @else
                                            <span class="att-ontime">On time</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $canAll ? 10 : 8 }}" class="att-empty">No clock entries for this date range.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <div class="att-card">
                <div class="att-card-head">
                    <h2>Monthly summary by employee</h2>
                    <button type="button" class="desk-btn desk-btn-sm desk-btn-primary" wire:click="downloadMonthlyExcel" wire:loading.attr="disabled">Download Excel</button>
                </div>
                <div class="att-table-wrap">
                    <table class="att-table att-table--summary">
                        <colgroup>
                            <col class="att-col-emp" />
                            <col class="att-col-num" />
                            <col class="att-col-num" />
                            <col class="att-col-time" />
                            <col class="att-col-time" />
                            <col class="att-col-num" />
                            <col class="att-col-time" />
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">Employee</th>
                                <th scope="col" class="att-num">Days</th>
                                <th scope="col" class="att-num">Entries</th>
                                <th scope="col" class="att-num">Worked</th>
                                <th scope="col" class="att-num">Break</th>
                                <th scope="col" class="att-num">Late days</th>
                                <th scope="col" class="att-num">Late</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($monthly as $row)
                                <tr>
                                    <td>
                                        <span class="att-emp">
                                            <span class="att-dot" style="background:{{ $colors[$row['user_id']] ?? '#64748b' }}"></span>
                                            <span>{{ $row['name'] }}</span>
                                        </span>
                                    </td>
                                    <td class="att-num tabular-nums">{{ $row['days'] }}</td>
                                    <td class="att-num tabular-nums">{{ $row['entries'] }}</td>
                                    <td class="att-num tabular-nums att-worked">{{ $row['worked'] }}</td>
                                    <td class="att-num tabular-nums">{{ $row['breaks'] }}</td>
                                    <td class="att-num tabular-nums">{{ $row['late_count'] }}</td>
                                    <td class="att-num tabular-nums">{{ $row['late_hm'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="att-empty">No attendance in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
        </div>
    </div>
</div>

@assets
<style>
.att-report-page{padding:0.5rem}
.att-report-body{padding:1rem 1.25rem 2rem;overflow:auto;flex:1;min-height:0}
.att-report-hero{display:flex;flex-wrap:wrap;justify-content:space-between;gap:1rem;align-items:flex-end;margin-bottom:1rem}
.att-report-title{font-size:1.35rem;font-weight:700;color:#0f172a;margin:0}
.att-report-sub{margin:.35rem 0 0;font-size:.875rem;color:#64748b}
.att-report-kpis{display:flex;gap:.75rem}
.att-kpi{background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:.55rem .9rem;min-width:4.5rem;text-align:center}
.att-kpi-n{display:block;font-size:1.25rem;font-weight:700;color:#0f172a}
.att-kpi-l{font-size:.7rem;text-transform:uppercase;letter-spacing:.04em;color:#64748b}
.att-kpi--warn .att-kpi-n{color:#b45309}
.att-report-filters{display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:.85rem 1rem;margin-bottom:.85rem}
.att-filter label{display:block;font-size:.75rem;font-weight:600;color:#64748b;margin-bottom:.25rem}
.att-filter .so-input{min-width:9rem}
.att-filter--grow{flex:1;min-width:12rem}
.att-filter-actions{display:flex;gap:.4rem;flex-wrap:wrap}
.att-legend{display:flex;flex-wrap:wrap;gap:.65rem 1rem;align-items:center;margin-bottom:.85rem;padding:.55rem .85rem;background:#fff;border:1px solid #e2e8f0;border-radius:10px}
.att-legend-title{font-size:.75rem;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.04em;margin-right:.25rem}
.att-legend-item{display:inline-flex;align-items:center;gap:.35rem;font-size:.85rem;color:#334155}
.att-dot{display:inline-block;width:.65rem;height:.65rem;border-radius:999px;flex-shrink:0;box-shadow:0 0 0 1px rgba(0,0,0,.12)}
.att-dot-cell{text-align:center;vertical-align:middle !important}
.att-tabs{display:flex;gap:.35rem;margin-bottom:.75rem}
.att-tab{border:1px solid #cbd5e1;background:#fff;border-radius:8px;padding:.4rem .9rem;font-size:.875rem;font-weight:600;color:#475569;cursor:pointer}
.att-tab.is-active{background:#1e3a5f;border-color:#1e3a5f;color:#fff}
.att-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;box-shadow:0 1px 2px rgba(15,23,42,.04)}
.att-card-head{display:flex;justify-content:space-between;align-items:center;gap:.75rem;padding:.85rem 1rem;border-bottom:1px solid #f1f5f9}
.att-card-head h2{margin:0;font-size:1rem;font-weight:700;color:#0f172a}
.att-table-wrap{overflow:auto;max-height:calc(100vh - 22rem)}
.att-table{width:100%;border-collapse:collapse;table-layout:fixed;font-size:.9rem}
.att-table th{text-align:left;padding:.65rem .85rem;background:#f8fafc;color:#475569;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;border-bottom:1px solid #e2e8f0;position:sticky;top:0;z-index:1;white-space:nowrap}
.att-table td{padding:.7rem .85rem;border-bottom:1px solid #f1f5f9;vertical-align:middle;color:#0f172a;white-space:nowrap}
.att-table tr:hover td{background:#f8fafc}
.att-table--summary .att-col-emp{width:28%}
.att-table--summary .att-col-num{width:10%}
.att-table--summary .att-col-time{width:14%}
.att-table th.att-num,
.att-table td.att-num{text-align:right}
.att-row-late td{background:#fff7ed}
.att-row-late:hover td{background:#ffedd5}
.att-emp{font-weight:600;display:inline-flex;align-items:center;gap:.45rem;min-width:0}
.att-emp > span:last-child{overflow:hidden;text-overflow:ellipsis}
.att-clock-cell .att-time{font-weight:700;font-size:1rem;color:#0f172a;line-height:1.2}
.att-clock-cell .att-open{color:#b45309;font-size:.95rem}
.att-when{font-size:.75rem;color:#64748b;margin-top:.15rem}
.att-loc-cell{white-space:normal !important;max-width:14rem;vertical-align:top !important}
.att-loc,.att-loc-link{display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;font-size:.78rem;line-height:1.35;color:#334155}
.att-loc-link{color:#1d4ed8;text-decoration:none}
.att-loc-link:hover{text-decoration:underline}
.att-loc-empty{color:#94a3b8}
.att-break-sub{font-size:.72rem;color:#64748b;margin-top:.2rem;white-space:normal;max-width:14rem;line-height:1.35}
.att-worked{font-weight:600}
.att-status{display:inline-flex;align-items:center;gap:.35rem;padding:.2rem .55rem;border-radius:999px;font-size:.75rem;font-weight:600}
.att-status-dot{width:.4rem;height:.4rem;border-radius:999px;background:currentColor}
.att-status--in{background:#ecfdf3;color:#067647}
.att-status--break{background:#fffaeb;color:#b54708}
.att-status--out{background:#f1f5f9;color:#475569}
.att-late{color:#c2410c;font-weight:700;font-size:.85rem}
.att-ontime{color:#64748b;font-size:.85rem}
.att-empty{text-align:center;color:#64748b;padding:2rem !important;white-space:normal !important}
.text-right{text-align:right}
@media (max-width:720px){
  .att-report-filters{flex-direction:column;align-items:stretch}
  .att-filter .so-input{width:100%;min-width:0}
}
</style>
@endassets
