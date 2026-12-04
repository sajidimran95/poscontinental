<?php

use App\Models\Company;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app'), Title('RTV Overselling')] class extends Component
{
    public bool $allow_rtv_oversell = false;

    public string $statusMessage = '';

    public function mount(): void
    {
        $company = auth()->user()?->company;
        $this->allow_rtv_oversell = (bool) ($company?->allow_rtv_oversell ?? false);
    }

    public function save(): void
    {
        $this->statusMessage = '';
        $this->validate([
            'allow_rtv_oversell' => ['boolean'],
        ]);

        $company = Company::query()->findOrFail(auth()->user()->company_id);
        $company->update([
            'allow_rtv_oversell' => $this->allow_rtv_oversell,
        ]);

        $this->statusMessage = 'RTV overselling saved: '
            .($this->allow_rtv_oversell
                ? 'ON (can return more than on-hand; stock may go negative)'
                : 'OFF (return qty cannot exceed on-hand stock)').'.';
    }
}; ?>

<div class="stamp-inv-page">
    <x-action-bar title="RTV Overselling" />

    @if ($statusMessage !== '')
        <div class="stamp-inv-flash stamp-inv-flash-ok" role="status">{{ $statusMessage }}</div>
    @endif

    @if ($errors->any())
        <div class="stamp-inv-flash stamp-inv-flash-err" role="alert">
            <strong>Could not save:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="stamp-inv-body">
        <form wire:submit.prevent="save" class="stamp-inv-form" style="max-width: 36rem;" autocomplete="off">
            <p class="stamp-inv-hint">
                Controls <strong>Return to Vendor</strong> stock rules when you Process an RTV.
                Separate from <strong>File → Overselling Settings</strong> (sales).
            </p>

            <h3 class="msa-section-title">Return above stock</h3>

            <label class="stamp-inv-field" style="display:flex;align-items:flex-start;gap:.75rem;cursor:pointer;padding:.5rem 0;">
                <input type="checkbox" wire:model="allow_rtv_oversell" style="margin-top:.35rem;width:1.15rem;height:1.15rem;" />
                <span>
                    <strong>Allow RTV qty above on-hand stock</strong>
                    <span class="block text-slate-600" style="font-size:.9em;line-height:1.4;margin-top:.35rem;">
                        When <strong>ON</strong>, you can Process an RTV even if return qty is higher than stock
                        (example: stock <strong>9</strong>, return <strong>10</strong> → on-hand becomes <strong>-1</strong>).<br />
                        When <strong>OFF</strong>, Process is blocked if any line exceeds on-hand.
                    </span>
                </span>
            </label>

            <div class="msa-field-grid" style="margin-top:1rem;">
                <div class="stamp-inv-field">
                    <span>Current rule</span>
                    <div class="desk-input" style="background:#f8fafc;display:flex;align-items:center;min-height:2.25rem;">
                        @if ($allow_rtv_oversell)
                            <span style="color:#0f766e;font-weight:600;">RTV overselling ON</span>
                        @else
                            <span style="color:#b45309;font-weight:600;">RTV overselling OFF — stock required</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="stamp-inv-actions" style="margin-top:1.25rem;">
                <button type="submit" class="desk-btn desk-btn-primary">Save</button>
                <a href="{{ route('purchasing.rtv.index') }}" wire:navigate class="desk-btn">Return to Vendor</a>
            </div>
        </form>
    </div>
</div>
