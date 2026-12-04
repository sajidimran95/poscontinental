<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Online store settings for an item (hide from store, featured, badge, online only).
 * Managed from the ecommerce admin (/ecom/admin).
 * online_only: sold on the online store although "Can sell" is off for the POS counter.
 */
class EcomProductSetting extends Model
{
    protected $fillable = ['company_id', 'item_id', 'is_hidden', 'is_featured', 'badge', 'sort_order', 'online_only'];

    protected function casts(): array
    {
        return [
            'is_hidden' => 'boolean',
            'is_featured' => 'boolean',
            'online_only' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    private static ?bool $ready = null;

    private static ?bool $onlineOnlyReady = null;

    /** @var array<int, array<int, array{badge: ?string, featured: bool}>> */
    private static array $mapCache = [];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** False until the ecom admin migration has run, so the store keeps working before it. */
    public static function ready(): bool
    {
        if (static::$ready !== null) {
            return static::$ready;
        }

        try {
            return static::$ready = Schema::hasTable('ecom_product_settings');
        } catch (Throwable) {
            return static::$ready = false;
        }
    }

    /** True once the "online only" column exists (second ecom admin migration). */
    public static function onlineOnlyReady(): bool
    {
        if (static::$onlineOnlyReady !== null) {
            return static::$onlineOnlyReady;
        }

        try {
            return static::$onlineOnlyReady = static::ready() && Schema::hasColumn('ecom_product_settings', 'online_only');
        } catch (Throwable) {
            return static::$onlineOnlyReady = false;
        }
    }

    /**
     * Badge / featured flags of one company, loaded once per request (only touched items have rows).
     *
     * @return array<int, array{badge: ?string, featured: bool}>
     */
    public static function mapFor(int $companyId): array
    {
        if (! static::ready()) {
            return [];
        }

        return static::$mapCache[$companyId] ??= static::query()
            ->where('company_id', $companyId)
            ->where(fn ($q) => $q->where('is_featured', true)->orWhereNotNull('badge'))
            ->get(['item_id', 'badge', 'is_featured'])
            ->mapWithKeys(fn (self $s) => [(int) $s->item_id => [
                'badge' => filled($s->badge) ? trim((string) $s->badge) : null,
                'featured' => (bool) $s->is_featured,
            ]])
            ->all();
    }

    /** @var array<int, array<int, true>> */
    private static array $onlineOnlyCache = [];

    /**
     * Item ids marked "online store only" for a company, as a lookup set.
     *
     * @return array<int, true>
     */
    public static function onlineOnlyIds(int $companyId): array
    {
        if (! static::onlineOnlyReady()) {
            return [];
        }

        return static::$onlineOnlyCache[$companyId] ??= static::query()
            ->where('company_id', $companyId)
            ->where('online_only', true)
            ->pluck('item_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();
    }

    public static function flushCache(): void
    {
        static::$mapCache = [];
        static::$onlineOnlyCache = [];
    }
}
