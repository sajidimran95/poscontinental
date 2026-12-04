<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EcomSavedListItem extends Model
{
    protected $fillable = ['ecom_saved_list_id', 'item_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(EcomSavedList::class, 'ecom_saved_list_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
