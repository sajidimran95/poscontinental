<?php

namespace App\Support;

use App\Models\Customer;

/**
 * Customer numbers and product details exactly as the old (approved) software sent them to MSA.
 * Altria / ITG / RJR have their store and product mapping built on these values, so the
 * weekly file must keep using them (new numbers = "new stores / new brands" = sales not credited).
 */
class MsaLegacy
{
    protected static ?array $data = null;

    protected static ?array $byIdName = null;

    protected static ?array $byId = null;

    protected static ?array $numbers = null;

    protected static function load(): void
    {
        if (self::$data !== null) {
            return;
        }
        $file = __DIR__.'/msa_legacy_data.php';
        self::$data = is_file($file) ? (array) require $file : ['customers' => [], 'items' => []];
        self::$byIdName = [];
        self::$byId = [];
        self::$numbers = [];
        $count = [];
        foreach (self::$data['customers'] ?? [] as $row) {
            $count[$row[0]] = ($count[$row[0]] ?? 0) + 1;
        }
        foreach (self::$data['customers'] ?? [] as $row) {
            [$cid, $name, $no, $type] = $row;
            self::$byIdName[$cid.'|'.$name] = [$no, $type];
            if ($count[$cid] === 1) {
                self::$byId[$cid] = [$no, $type];
            }
            self::$numbers[$no] = true;
        }
    }

    public static function normName(?string $name): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $name)) ?? '';
    }

    /** @return array{0:string,1:string}|null [old customer number, store type] */
    public static function customer(?Customer $customer): ?array
    {
        if (! $customer) {
            return null;
        }
        self::load();
        $cid = strtoupper(trim((string) ($customer->customer_id ?? '')));
        $name = self::normName($customer->company_name ?: $customer->contact);

        return self::$byIdName[$cid.'|'.$name] ?? self::$byId[$cid] ?? null;
    }

    /** True when the old product and our item share at least one name word (item code not reused). */
    public static function sameProduct(string $oldDesc, string $ourDesc): bool
    {
        $words = function (string $s): array {
            preg_match_all('/[A-Z]{3,}/', strtoupper($s), $m);

            return array_diff(array_unique($m[0]), ['THE', 'FOR', 'PACK', 'BOX', 'KING']);
        };
        $old = $words($oldDesc);
        if ($old === []) {
            return true;
        }

        return array_intersect($old, $words($ourDesc)) !== [];
    }

    public static function isLegacyNumber(string $no): bool
    {
        self::load();

        return isset(self::$numbers[$no]);
    }

    /**
     * Old BID data for a 14-char SKU.
     *
     * @return array{upc:string,unit:string,flag:string,nacs:string,cat:string,uom:string,mfg:string,alt:string,desc:string}|null
     */
    public static function item(string $sku14): ?array
    {
        self::load();
        $row = self::$data['items'][$sku14] ?? null;
        if (! $row) {
            return null;
        }

        return array_combine(['upc', 'unit', 'flag', 'nacs', 'cat', 'uom', 'mfg', 'alt', 'desc'], array_pad($row, 9, ''));
    }
}
