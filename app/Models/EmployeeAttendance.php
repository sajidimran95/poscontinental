<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeAttendance extends Model
{
    protected $fillable = [
        'company_id', 'user_id', 'clock_in_at', 'clock_out_at', 'status', 'notes',
        'clock_in_latitude', 'clock_in_longitude', 'clock_in_address',
        'clock_out_latitude', 'clock_out_longitude', 'clock_out_address',
    ];

    protected function casts(): array
    {
        return [
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'clock_in_latitude' => 'float',
            'clock_in_longitude' => 'float',
            'clock_out_latitude' => 'float',
            'clock_out_longitude' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function breaks(): HasMany
    {
        return $this->hasMany(EmployeeAttendanceBreak::class, 'attendance_id');
    }

    public function totalBreakSeconds(?Carbon $until = null): int
    {
        $until = $until ?: Carbon::now();
        $total = 0;

        foreach ($this->breaks as $break) {
            $start = $break->break_start_at;
            $end = $break->break_end_at ?: $until;
            if ($start && $end) {
                $total += max(0, $end->getTimestamp() - $start->getTimestamp());
            }
        }

        return $total;
    }

    public function workedSeconds(?Carbon $until = null): int
    {
        $until = $until ?: ($this->clock_out_at ?: Carbon::now());
        if (! $this->clock_in_at) {
            return 0;
        }

        $elapsed = max(0, $until->getTimestamp() - $this->clock_in_at->getTimestamp());

        return max(0, $elapsed - $this->totalBreakSeconds($until));
    }

    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return sprintf('%02d:%02d:%02d', $h, $m, $s);
    }

    /** Late minutes → H:MM (e.g. 90 → 1:30). */
    public static function formatLateHhMm(int $minutes): string
    {
        $minutes = max(0, $minutes);
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return sprintf('%d:%02d', $h, $m);
    }

    /** Minutes late vs expected start (HH:MM), 0 if on time / early. */
    public function lateMinutes(string $expectedStart = '09:00'): int
    {
        if (! $this->clock_in_at) {
            return 0;
        }

        $tz = config('app.timezone', 'UTC');
        $in = $this->clock_in_at->copy()->timezone($tz);
        [$h, $m] = array_map('intval', explode(':', $expectedStart));
        $expected = $in->copy()->startOfDay()->setTime($h, $m, 0);
        if ($in->lte($expected)) {
            return 0;
        }

        return (int) $expected->diffInMinutes($in);
    }
}
