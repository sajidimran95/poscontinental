<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderRevision extends Model
{
    protected $fillable = [
        'company_id', 'sales_order_id', 'user_id', 'source',
        'old_total', 'new_total', 'old_lines', 'new_lines', 'changes',
    ];

    protected function casts(): array
    {
        return [
            'old_total' => 'decimal:4',
            'new_total' => 'decimal:4',
            'old_lines' => 'array',
            'new_lines' => 'array',
            'changes' => 'array',
        ];
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
