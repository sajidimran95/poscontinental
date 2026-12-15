<?php

namespace App\Livewire;

use App\Services\AttendanceService;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class AttendanceHomeClock extends Component
{
    public string $flash = '';

    public function mount(): void
    {
        abort_unless($this->canUseClock(), 403);
    }

    public function render()
    {
        $status = app(AttendanceService::class)->status(auth()->user());

        return view('livewire.attendance-home-clock', [
            'status' => $status,
            'canEdit' => $this->canEditClock(),
        ]);
    }

    public function clockIn(?float $latitude = null, ?float $longitude = null): void
    {
        $this->runAction(
            fn () => app(AttendanceService::class)->clockIn(auth()->user(), null, $latitude, $longitude),
            'Clocked in.'
        );
    }

    public function startBreak(): void
    {
        $this->runAction(fn () => app(AttendanceService::class)->startBreak(auth()->user()), 'Break started.');
    }

    public function endBreak(): void
    {
        $this->runAction(fn () => app(AttendanceService::class)->endBreak(auth()->user()), 'Break ended.');
    }

    public function clockOut(?float $latitude = null, ?float $longitude = null): void
    {
        $this->runAction(
            fn () => app(AttendanceService::class)->clockOut(auth()->user(), null, $latitude, $longitude),
            'Clocked out.'
        );
    }

    protected function runAction(callable $action, string $ok): void
    {
        abort_unless($this->canEditClock(), 403);
        try {
            $action();
            $this->flash = $ok;
        } catch (ValidationException $e) {
            $this->flash = collect($e->errors())->flatten()->first() ?: 'Unable to update time clock.';
        }
    }

    protected function canUseClock(): bool
    {
        return auth()->check();
    }

    protected function canEditClock(): bool
    {
        return auth()->check();
    }
}
