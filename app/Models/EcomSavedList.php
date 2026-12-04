<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer's named storefront order list (e.g. "Weekly tobacco"). */
class EcomSavedList extends Model
{
    protected $fillable = ['company_id', 'customer_id', 'name'];

    public function items(): HasMany
    {
        return $this->hasMany(EcomSavedListItem::class, 'ecom_saved_list_id');
    }
}
