<?php

return [
    /*
    | Expected clock-in time (company local timezone) used for "late" counts.
    | Format: HH:MM (24h).
    */
    'expected_start' => env('ATTENDANCE_EXPECTED_START', '09:00'),

    /*
    | Grace minutes before a clock-in counts as late.
    */
    'late_grace_minutes' => (int) env('ATTENDANCE_LATE_GRACE', 5),
];
