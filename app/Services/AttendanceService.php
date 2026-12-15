<?php

namespace App\Services;

use App\Models\EmployeeAttendance;
use App\Models\EmployeeAttendanceBreak;
use App\Models\User;
use App\Support\AttendanceGeo;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public function status(User $user): array
    {
        $attendance = EmployeeAttendance::query()
            ->with('breaks')
            ->where('company_id', $user->company_id)
            ->where('user_id', $user->id)
            ->whereIn('status', ['clocked_in', 'on_break'])
            ->latest('clock_in_at')
            ->first();

        if (! $attendance) {
            return [
                'state' => 'clocked_out',
                'clock_in_at' => null,
                'break_start_at' => null,
                'worked_seconds' => 0,
                'break_seconds' => 0,
                'worked_label' => '00:00:00',
                'break_label' => '00:00:00',
                'clock_in_address' => null,
            ];
        }

        $openBreak = $attendance->breaks->firstWhere('break_end_at', null);
        $worked = $attendance->workedSeconds();
        $breakSecs = $attendance->totalBreakSeconds();

        return [
            'state' => $attendance->status,
            'clock_in_at' => optional($attendance->clock_in_at)->toIso8601String(),
            'break_start_at' => optional(optional($openBreak)->break_start_at)->toIso8601String(),
            'worked_seconds' => $worked,
            'break_seconds' => $breakSecs,
            'worked_label' => EmployeeAttendance::formatDuration($worked),
            'break_label' => EmployeeAttendance::formatDuration($breakSecs),
            'clock_in_address' => $attendance->clock_in_address,
        ];
    }

    public function clockIn(User $user, ?string $notes = null, ?float $latitude = null, ?float $longitude = null): array
    {
        $open = EmployeeAttendance::query()
            ->where('company_id', $user->company_id)
            ->where('user_id', $user->id)
            ->whereIn('status', ['clocked_in', 'on_break'])
            ->first();

        if ($open) {
            throw ValidationException::withMessages(['attendance' => 'You are already clocked in.']);
        }

        $geo = AttendanceGeo::normalize($latitude, $longitude);

        EmployeeAttendance::query()->create([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'clock_in_at' => Carbon::now(),
            'status' => 'clocked_in',
            'notes' => $notes,
            'clock_in_latitude' => $geo['latitude'],
            'clock_in_longitude' => $geo['longitude'],
            'clock_in_address' => $geo['address'],
        ]);

        return $this->status($user);
    }

    public function startBreak(User $user, ?string $reason = null): array
    {
        $attendance = EmployeeAttendance::query()
            ->where('company_id', $user->company_id)
            ->where('user_id', $user->id)
            ->where('status', 'clocked_in')
            ->first();

        if (! $attendance) {
            throw ValidationException::withMessages(['attendance' => 'Please clock in first.']);
        }

        DB::transaction(function () use ($attendance, $reason) {
            EmployeeAttendanceBreak::query()->create([
                'attendance_id' => $attendance->id,
                'break_start_at' => Carbon::now(),
                'reason' => $reason,
            ]);
            $attendance->update(['status' => 'on_break']);
        });

        return $this->status($user);
    }

    public function endBreak(User $user): array
    {
        $attendance = EmployeeAttendance::query()
            ->where('company_id', $user->company_id)
            ->where('user_id', $user->id)
            ->where('status', 'on_break')
            ->first();

        if (! $attendance) {
            throw ValidationException::withMessages(['attendance' => 'You are not on a break.']);
        }

        DB::transaction(function () use ($attendance) {
            $openBreak = EmployeeAttendanceBreak::query()
                ->where('attendance_id', $attendance->id)
                ->whereNull('break_end_at')
                ->latest('break_start_at')
                ->first();
            if ($openBreak) {
                $openBreak->update(['break_end_at' => Carbon::now()]);
            }
            $attendance->update(['status' => 'clocked_in']);
        });

        return $this->status($user);
    }

    public function clockOut(User $user, ?string $notes = null, ?float $latitude = null, ?float $longitude = null): array
    {
        $attendance = EmployeeAttendance::query()
            ->where('company_id', $user->company_id)
            ->where('user_id', $user->id)
            ->whereIn('status', ['clocked_in', 'on_break'])
            ->first();

        if (! $attendance) {
            throw ValidationException::withMessages(['attendance' => 'You are not clocked in.']);
        }

        $geo = AttendanceGeo::normalize($latitude, $longitude);

        DB::transaction(function () use ($attendance, $notes, $geo) {
            $openBreak = EmployeeAttendanceBreak::query()
                ->where('attendance_id', $attendance->id)
                ->whereNull('break_end_at')
                ->latest('break_start_at')
                ->first();
            if ($openBreak) {
                $openBreak->update(['break_end_at' => Carbon::now()]);
            }
            $attendance->update([
                'clock_out_at' => Carbon::now(),
                'status' => 'clocked_out',
                'notes' => $notes !== null && $notes !== '' ? $notes : $attendance->notes,
                'clock_out_latitude' => $geo['latitude'],
                'clock_out_longitude' => $geo['longitude'],
                'clock_out_address' => $geo['address'],
            ]);
        });

        return $this->status($user);
    }

    public function expectedStart(): string
    {
        return (string) config('attendance.expected_start', '09:00');
    }

    public function lateGraceMinutes(): int
    {
        return max(0, (int) config('attendance.late_grace_minutes', 5));
    }

    /** Late minutes after grace; 0 = on time. */
    public function lateMinutes(EmployeeAttendance $row): int
    {
        $raw = $row->lateMinutes($this->expectedStart());
        $grace = $this->lateGraceMinutes();

        return max(0, $raw - $grace);
    }
}
