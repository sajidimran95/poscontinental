<?php

use App\Models\Company;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app'), Title('Company Settings')] class extends Component
{
    public string $code = '';

    public string $name = '';

    public string $address = '';

    public string $city = '';

    public string $state = '';

    public string $zip_code = '';

    public string $phone = '';

    public string $fax = '';

    public string $email = '';

    public string $contact_name = '';

    public string $fein_no = '';

    public string $secondary_tob_number = '';

    public string $secondary_cig_number = '';

    public string $msa_distributor_id = '';

    public string $transmitter_account_number = '';

    public bool $is_active = true;

    public bool $print_secondary_invoice_with_item_barcodes = false;

    public string $edi_vendor_name = '';

    public string $statusMessage = '';

    public function mount(): void
    {
        $this->loadCompany();
    }

    public function loadCompany(): void
    {
        $company = auth()->user()->company;
        $this->code = (string) ($company?->code ?? '');
        $this->name = (string) ($company?->name ?? '');
        $this->address = (string) ($company?->address ?? '');
        $this->city = (string) ($company?->city ?? '');
        $this->state = (string) ($company?->state ?? '');
        $this->zip_code = (string) ($company?->zip_code ?? '');
        $this->phone = (string) ($company?->phone ?? '');
        $this->fax = (string) ($company?->fax ?? '');
        $this->email = (string) ($company?->email ?? '');
        $this->contact_name = (string) ($company?->contact_name ?? '');
        $this->fein_no = (string) ($company?->fein_no ?? '');
        $this->secondary_tob_number = (string) (
            $company?->secondary_tob_number
            ?: ($company?->state_license_number ?? '')
        );
        $this->secondary_cig_number = (string) (
            $company?->secondary_cig_number
            ?: ($company?->state_license_number ?? '')
        );
        $this->msa_distributor_id = (string) ($company?->msa_distributor_id ?? '');
        $this->transmitter_account_number = (string) ($company?->transmitter_account_number ?? '');
        $this->is_active = (bool) ($company?->is_active ?? true);
        $this->print_secondary_invoice_with_item_barcodes = (bool) ($company?->print_secondary_invoice_with_item_barcodes ?? false);
        $this->edi_vendor_name = (string) ($company?->edi_vendor_name ?: strtoupper((string) ($company?->name ?? '')));
    }

    public function save(): void
    {
        $this->statusMessage = '';
        $this->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:2'],
            'zip_code' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:40'],
            'fax' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'fein_no' => ['required', 'string', 'max:32', 'regex:/^[0-9\-]+$/'],
            'secondary_tob_number' => ['required', 'string', 'max:20', 'regex:/^[0-9]+$/'],
            'secondary_cig_number' => ['required', 'string', 'max:20', 'regex:/^[0-9]+$/'],
            'msa_distributor_id' => ['required', 'string', 'min:8', 'max:20', 'regex:/^[0-9]+$/'],
            'transmitter_account_number' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]*$/'],
            'is_active' => ['boolean'],
            'print_secondary_invoice_with_item_barcodes' => ['boolean'],
            'edi_vendor_name' => ['nullable', 'string', 'max:30'],
        ], [
            'fein_no.required' => 'Company FEIN is required for MSA tobacco filing.',
            'fein_no.regex' => 'FEIN must be digits (dashes allowed).',
            'secondary_tob_number.required' => 'Secondary Tob Number is required (OTP / tobacco MSA reports).',
            'secondary_tob_number.regex' => 'Secondary Tob Number must be numeric.',
            'secondary_cig_number.required' => 'Secondary Cig Number is required (cigarette MSA reports).',
            'secondary_cig_number.regex' => 'Secondary Cig Number must be numeric.',
            'msa_distributor_id.required' => 'MSA ID (distributor DID) is required for HID/TOT on the MSA sales file.',
            'msa_distributor_id.regex' => 'MSA ID must be numeric.',
            'msa_distributor_id.min' => 'MSA ID must be at least 8 digits.',
            'transmitter_account_number.regex' => 'Transmitter must be numeric (State Employer Account Number).',
        ]);

        $company = Company::query()->findOrFail(auth()->user()->company_id);

        $codeTaken = Company::query()
            ->where('code', $this->code)
            ->where('id', '!=', $company->id)
            ->exists();
        if ($codeTaken) {
            $this->addError('code', 'That company code is already in use.');

            return;
        }

        $addressChanged =
            (string) ($company->address ?? '') !== $this->address
            || (string) ($company->city ?? '') !== $this->city
            || (string) ($company->state ?? '') !== strtoupper($this->state)
            || (string) ($company->zip_code ?? '') !== $this->zip_code;

        $company->update([
            'code' => $this->code,
            'name' => $this->name,
            'address' => $this->address !== '' ? $this->address : null,
            'city' => $this->city !== '' ? $this->city : null,
            'state' => $this->state !== '' ? strtoupper($this->state) : null,
            'zip_code' => $this->zip_code !== '' ? $this->zip_code : null,
            'phone' => $this->phone !== '' ? $this->phone : null,
            'fax' => $this->fax !== '' ? $this->fax : null,
            'email' => $this->email !== '' ? $this->email : null,
            'contact_name' => $this->contact_name !== '' ? $this->contact_name : null,
            'fein_no' => $this->fein_no,
            'secondary_tob_number' => $this->secondary_tob_number,
            'secondary_cig_number' => $this->secondary_cig_number,
            'msa_distributor_id' => $this->msa_distributor_id !== '' ? $this->msa_distributor_id : null,
            // Keep legacy column in sync for older tools; UI no longer uses State License.
            'state_license_number' => $this->secondary_cig_number !== ''
                ? $this->secondary_cig_number
                : $this->secondary_tob_number,
            'transmitter_account_number' => $this->transmitter_account_number !== ''
                ? $this->transmitter_account_number
                : null,
            'is_active' => $this->is_active,
            'print_secondary_invoice_with_item_barcodes' => $this->print_secondary_invoice_with_item_barcodes,
            'edi_vendor_name' => $this->edi_vendor_name !== '' ? $this->edi_vendor_name : null,
        ]);

        session(['company_name' => $company->name]);
        $this->statusMessage = 'Company settings saved. Address & contact now print on invoices, sales orders, and other PDFs.';

        // Geocode after the response so Save is not blocked by the map API.
        if ($addressChanged) {
            $companyId = (int) $company->id;
            dispatch(function () use ($companyId): void {
                if (! \Illuminate\Support\Facades\Schema::hasColumn('companies', 'shipping_latitude')) {
                    return;
                }
                $row = Company::query()->find($companyId);
                if (! $row) {
                    return;
                }
                try {
                    $geo = app(\App\Services\Delivery\RouteOptimizationService::class)
                        ->geocode($row->fresh()->formattedAddress());
                } catch (\Throwable) {
                    return;
                }
                if (! is_array($geo) || ! isset($geo['lat'], $geo['lng'])) {
                    return;
                }
                $row->forceFill([
                    'shipping_latitude' => $geo['lat'],
                    'shipping_longitude' => $geo['lng'],
                ])->save();
            })->afterResponse();
        }
    }
}; ?>

<div class="stamp-inv-page">
    <x-action-bar title="Company Settings" />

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
        <form wire:submit.prevent="save" class="stamp-inv-form" style="max-width: 40rem;" autocomplete="off">
            <p class="stamp-inv-hint">
                System company identity for documents and Michigan MSA filing.
                Overselling is configured under <strong>File → Overselling Settings</strong>.
            </p>

            <h3 class="msa-section-title">Company</h3>
            <div class="msa-field-grid">
                <label class="stamp-inv-field">
                    <span>Company Code <em>*</em></span>
                    <input type="text" wire:model.blur="code" class="desk-input" placeholder="Company code" />
                </label>
                <label class="stamp-inv-field">
                    <span>Active</span>
                    <select wire:model="is_active" class="desk-select">
                        <option value="1">Yes</option>
                        <option value="0">No</option>
                    </select>
                </label>
            </div>

            <label class="stamp-inv-field">
                <span>Company Name <em>*</em></span>
                <input type="text" wire:model.blur="name" class="desk-input" placeholder="Company name" />
            </label>

            <label class="stamp-inv-field">
                <span>Contact Name</span>
                <input type="text" wire:model.blur="contact_name" class="desk-input" placeholder="Contact name" />
            </label>

            <h3 class="msa-section-title">Address (prints on invoices &amp; sales docs)</h3>
            <label class="stamp-inv-field">
                <span>Street Address</span>
                <input type="text" wire:model.blur="address" class="desk-input" placeholder="Street address" />
            </label>
            <div class="msa-field-grid" style="grid-template-columns: 1.4fr 0.6fr 0.8fr;">
                <label class="stamp-inv-field">
                    <span>City</span>
                    <input type="text" wire:model.blur="city" class="desk-input" placeholder="City" />
                </label>
                <label class="stamp-inv-field">
                    <span>State</span>
                    <input type="text" wire:model.blur="state" class="desk-input" maxlength="2" placeholder="State" />
                </label>
                <label class="stamp-inv-field">
                    <span>ZIP</span>
                    <input type="text" wire:model.blur="zip_code" class="desk-input" placeholder="ZIP" />
                </label>
            </div>

            <h3 class="msa-section-title">Contact</h3>
            <div class="msa-field-grid">
                <label class="stamp-inv-field">
                    <span>Phone</span>
                    <input type="text" wire:model.blur="phone" class="desk-input" placeholder="Phone number" />
                </label>
                <label class="stamp-inv-field">
                    <span>Fax</span>
                    <input type="text" wire:model.blur="fax" class="desk-input" placeholder="Fax number" />
                </label>
            </div>
            <label class="stamp-inv-field">
                <span>Email</span>
                <input type="email" wire:model.blur="email" class="desk-input" placeholder="Email" />
            </label>

            <h3 class="msa-section-title">MSA / Tobacco filing</h3>
            <label class="stamp-inv-field">
                <span>Company FEIN <em>*</em></span>
                <input type="text" wire:model.blur="fein_no" class="desk-input" placeholder="FEIN number" />
            </label>
            <div class="msa-field-grid">
                <label class="stamp-inv-field">
                    <span>Secondary Tob Number <em>*</em></span>
                    <input type="text" wire:model.blur="secondary_tob_number" class="desk-input" placeholder="Tobacco license number" />
                    <small class="item-hint" style="display:block;margin-top:.25rem;color:#64748b;">Used on tobacco (OTP) MSA reports</small>
                </label>
                <label class="stamp-inv-field">
                    <span>Secondary Cig Number <em>*</em></span>
                    <input type="text" wire:model.blur="secondary_cig_number" class="desk-input" placeholder="Cigarette license number" />
                    <small class="item-hint" style="display:block;margin-top:.25rem;color:#64748b;">Used on cigarette MSA reports</small>
                </label>
            </div>
            <label class="stamp-inv-field">
                <span>MSA ID <em>*</em></span>
                <input type="text" wire:model.blur="msa_distributor_id" class="desk-input" placeholder="MSA ID number" maxlength="20" />
                <small class="item-hint" style="display:block;margin-top:.25rem;color:#64748b;">MSAi distributor DID — written into HID/TOT on the MSA Report TXT (not Secondary Tob/Cig #).</small>
            </label>
            <label class="stamp-inv-field">
                <span>Transmitter <small>(State Employer Account #)</small></span>
                <input type="text" wire:model.blur="transmitter_account_number" class="desk-input" placeholder="Account number (optional)" />
            </label>

            <h3 class="msa-section-title">Invoice print</h3>
            <p class="stamp-inv-hint" style="margin-top:0;">
                Matches the Continental invoice templates. Choose one layout; print never mixes both.
            </p>
            <label class="stamp-inv-field">
                <span>EDI invoice vendor name</span>
                <input type="text" wire:model.blur="edi_vendor_name" class="desk-input" maxlength="30" />
                <small class="item-hint" style="display:block;margin-top:.25rem;color:#64748b;">Name sent in the "A" record of EDI invoices (max 30 characters). Defaults to the company name.</small>
            </label>
            <label class="stamp-inv-field" style="display:flex;align-items:flex-start;gap:.75rem;cursor:pointer;padding:.25rem 0 0.75rem;">
                <input type="checkbox" wire:model="print_secondary_invoice_with_item_barcodes" style="margin-top:.35rem;width:1.15rem;height:1.15rem;" />
                <span>
                    <strong>Use secondary invoice (item barcodes)</strong>
                    <span class="block text-slate-600" style="font-size:.9em;line-height:1.4;margin-top:.35rem;">
                        Off: primary invoice (<code>invoice_sample</code>) — item codes, no product barcodes.
                        On: secondary invoice (<code>invoice_barcode_sample</code>) — quantity column includes each item’s UPC barcode.
                    </span>
                </span>
            </label>

            <div class="stamp-inv-actions">
                <button type="submit" class="desk-btn desk-btn-primary">Save Settings</button>
                <a href="{{ route('reports.msa') }}" wire:navigate class="desk-btn">Back to MSA Report</a>
            </div>
        </form>
    </div>
</div>
