<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Models\Company;
use App\Support\Store\StoreCatalog;
use Illuminate\Http\Request;

/** Online store settings on the company row (same fields as the store's settings screen). */
class EcomAdminSettingsController extends EcomAdminController
{
    public function edit()
    {
        $company = $this->companyRow();
        $cid = (int) $company->id;
        $saved = array_values(array_filter(array_map('intval', (array) $company->ecommerce_nav_category_ids)));

        return view('ecom-admin.settings.edit', [
            'company' => $company,
            'navCustom' => $saved !== [],
            'navIds' => $saved !== [] ? $saved : StoreCatalog::navCategories($cid, StoreCatalog::HEADER_CATEGORY_LIMIT)->pluck('id')->all(),
            'storeCategories' => StoreCatalog::categories($cid),
            'limit' => StoreCatalog::HEADER_CATEGORY_LIMIT,
            'sellableCount' => StoreCatalog::query($cid)->count(),
        ]);
    }

    public function update(Request $request)
    {
        $company = $this->companyRow();
        $cid = (int) $company->id;
        $request->merge(['ecommerce_enabled' => $request->boolean('ecommerce_enabled')]);

        $data = $request->validate([
            'ecommerce_enabled' => ['boolean'],
            'store_name' => ['nullable', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:191'],
            'hours' => ['nullable', 'string', 'max:160'],
            'nav_mode' => ['nullable', 'in:auto,custom'],
            'nav' => ['nullable', 'array', 'max:'.StoreCatalog::HEADER_CATEGORY_LIMIT],
            'nav.*' => ['nullable', 'integer'],
        ], [
            'email.email' => 'Enter a valid store email.',
        ]);

        $storeIds = StoreCatalog::categories($cid)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $nav = array_values(array_unique(array_filter(
            array_map('intval', (array) ($data['nav'] ?? [])),
            fn (int $id) => $id > 0 && in_array($id, $storeIds, true),
        )));
        $nav = array_slice($nav, 0, StoreCatalog::HEADER_CATEGORY_LIMIT);
        $custom = ($data['nav_mode'] ?? 'auto') === 'custom' && $nav !== [];

        $company->update([
            'ecommerce_enabled' => (bool) $data['ecommerce_enabled'],
            'ecommerce_store_name' => trim((string) ($data['store_name'] ?? '')) ?: null,
            'ecommerce_tagline' => trim((string) ($data['tagline'] ?? '')) ?: null,
            'ecommerce_phone' => trim((string) ($data['phone'] ?? '')) ?: null,
            'ecommerce_email' => trim((string) ($data['email'] ?? '')) ?: null,
            'ecommerce_hours' => trim((string) ($data['hours'] ?? '')) ?: null,
            'ecommerce_nav_category_ids' => $custom ? $nav : null,
        ]);
        StoreCatalog::forgetCache($cid);

        return redirect()->route('ecom.admin.settings')->with('status', 'Store settings saved. The online store is '.($company->ecommerce_enabled ? 'ON' : 'OFF').'.');
    }

    private function companyRow(): Company
    {
        return Company::query()->findOrFail($this->companyId());
    }
}
