<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * One owner with several stores: every store is a normal customer tagged with this group.
 * The group signs in to the online store with its own login ID / password and switches
 * between its stores; orders are always placed under the selected store (customer).
 */
class CustomerGroup extends Model
{
    protected $fillable = [
        'company_id',
        'name',
        'login_id',
        'password',
        'is_active',
        'notes',
        'last_customer_id',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public static function normalizeLoginId(?string $loginId): string
    {
        return mb_strtolower(trim((string) $loginId));
    }

    /**
     * Groups for pickers (POS order, customer form). Empty until the migration has run,
     * so screens keep working if code is deployed before `php artisan migrate`.
     *
     * @return Collection<int, self>
     */
    public static function pickerOptions(int $companyId): Collection
    {
        try {
            return static::query()
                ->where('company_id', $companyId)
                ->orderBy('name')
                ->get(['id', 'name', 'is_active']);
        } catch (QueryException) {
            return collect();
        }
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** Stores the group can order for (active customers), sorted by name. */
    public function stores(): Builder
    {
        $query = Customer::query()
            ->where('company_id', $this->company_id)
            ->where('customer_group_id', $this->id)
            ->where('is_inactive', false);

        return Customer::orderForNameSearch($query);
    }
}
