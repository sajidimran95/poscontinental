<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $fillable = [
        'code', 'name', 'address', 'city', 'state', 'zip_code',
        'phone', 'fax', 'email', 'contact_name',
        'fein_no',
        'secondary_tob_number',
        'secondary_cig_number',
        'msa_distributor_id',
        'state_license_number',
        'transmitter_account_number',
        'is_active',
        'mail_mailer', 'mail_host', 'mail_port', 'mail_username', 'mail_password',
        'mail_encryption', 'mail_from_address', 'mail_from_name',
        'allow_negative_stock',
        'allow_rtv_oversell',
        'japs_ai_enabled', 'japs_ai_api_key', 'japs_ai_model', 'japs_ai_widget_enabled',
        'japs_ai_digest_enabled', 'japs_ai_match_tolerance',
        'shipping_latitude', 'shipping_longitude',
        'ecommerce_enabled', 'ecommerce_store_name', 'ecommerce_tagline',
        'ecommerce_phone', 'ecommerce_email', 'ecommerce_hours',
        'ecommerce_nav_category_ids',
        'print_secondary_invoice_with_item_barcodes',
        'edi_vendor_name',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'allow_negative_stock' => 'boolean',
            'allow_rtv_oversell' => 'boolean',
            'mail_password' => 'encrypted',
            'japs_ai_enabled' => 'boolean',
            'japs_ai_api_key' => 'encrypted',
            'japs_ai_widget_enabled' => 'boolean',
            'japs_ai_digest_enabled' => 'boolean',
            'japs_ai_match_tolerance' => 'decimal:2',
            'ecommerce_enabled' => 'boolean',
            'ecommerce_nav_category_ids' => 'array',
            'print_secondary_invoice_with_item_barcodes' => 'boolean',
        ];
    }

    /**
     * Read an `encrypted` column without throwing.
     *
     * Encrypted values are tied to the APP_KEY of the install that saved them. The
     * offline desktop app has its own APP_KEY, so after sync it cannot decrypt the
     * server's AI key / mail password — return null there instead of crashing.
     */
    public function decryptedOrNull(string $attribute): ?string
    {
        try {
            $value = $this->getAttribute($attribute);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            return null;
        }

        $value = trim((string) ($value ?? ''));

        return $value !== '' ? $value : null;
    }

    public function printsSecondaryInvoiceWithItemBarcodes(): bool
    {
        return (bool) ($this->print_secondary_invoice_with_item_barcodes ?? false);
    }

    public function allowsNegativeStock(): bool
    {
        return (bool) ($this->allow_negative_stock ?? true);
    }

    /** When true, Return to Vendor may reduce stock below zero. */
    public function allowsRtvOversell(): bool
    {
        return (bool) ($this->allow_rtv_oversell ?? false);
    }

    /**
     * MSA StateLicenseNumber: OTP uses secondary tob #; cigarettes use secondary cig #.
     * Falls back to legacy state_license_number when the product field is empty.
     */
    public function msaLicenseNumber(?string $product = null): string
    {
        $product = $product === 'otp' ? 'otp' : 'cigarettes';
        $raw = $product === 'otp'
            ? ($this->secondary_tob_number ?: $this->state_license_number)
            : ($this->secondary_cig_number ?: $this->state_license_number);

        return preg_replace('/\D+/', '', (string) $raw) ?: '';
    }

    /**
     * MSAi MULTICAT Distributor ID / DID (HID/TOT columns 4–11).
     * Distinct from Secondary Tob/Cig license numbers.
     */
    public function msaDistributorId(): string
    {
        $raw = preg_replace('/\D+/', '', (string) ($this->msa_distributor_id ?? '')) ?: '';

        return $raw;
    }

    public function msaLicenseLabel(string $product): string
    {
        return $product === 'otp' ? 'Secondary Tob Number' : 'Secondary Cig Number';
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Full street address for delivery routing (Company Settings). */
    public function formattedAddress(): string
    {
        return collect([$this->address, $this->city, $this->state, $this->zip_code, 'USA'])
            ->filter(fn ($part) => trim((string) $part) !== '')
            ->implode(', ');
    }

    /** Street line for invoices / sales order letterhead. */
    public function letterheadAddress(): string
    {
        $address = trim((string) $this->address);
        if ($address !== '') {
            return strtoupper($address);
        }

        return (string) config('company.address', '3802 TRADE CENTER DR');
    }

    /** City, ST ZIP line for letterhead. */
    public function letterheadCityLine(): string
    {
        $city = trim((string) $this->city);
        $state = strtoupper(trim((string) $this->state));
        $zip = trim((string) $this->zip_code);

        if ($city !== '' || $state !== '' || $zip !== '') {
            $left = collect([$city !== '' ? strtoupper($city) : null, $state !== '' ? $state : null])
                ->filter()
                ->implode(', ');

            return trim($left.($zip !== '' ? ' '.$zip : ''));
        }

        return (string) config('company.city_line', 'ANN ARBOR, MI 48108');
    }

    public function letterheadTel(): string
    {
        $phone = preg_replace('/\s+/', '', (string) $this->phone);
        if ($phone !== '') {
            return str_starts_with(strtolower($phone), 'tel') ? $phone : 'Tel:'.$phone;
        }

        return (string) config('company.tel', 'Tel:7346773510');
    }

    public function letterheadFax(): string
    {
        $fax = preg_replace('/\s+/', '', (string) $this->fax);
        if ($fax !== '') {
            return str_starts_with(strtolower($fax), 'fax') ? $fax : 'Fax:'.$fax;
        }

        return (string) config('company.fax', 'Fax:7346773567');
    }

    /**
     * @return array{companyAddress: string, companyCityLine: string, companyTel: string, companyFax: string, companyEmail: string, companyContact: string}
     */
    public function letterhead(): array
    {
        return [
            'companyAddress' => $this->letterheadAddress(),
            'companyCityLine' => $this->letterheadCityLine(),
            'companyTel' => $this->letterheadTel(),
            'companyFax' => $this->letterheadFax(),
            'companyEmail' => trim((string) $this->email),
            'companyContact' => trim((string) $this->contact_name),
        ];
    }
}
