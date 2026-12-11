<?php

use App\Models\Item;
use App\Models\SalesOrderLine;
use App\Services\InventoryService;
use Illuminate\Database\Migrations\Migration;

/**
 * Credit Memo sales orders were incorrectly counted in allocated_qty.
 * Rebuild allocated for every item that has allocation or open order lines.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = Item::query()
            ->where('allocated_qty', '>', 0)
            ->pluck('id')
            ->merge(
                SalesOrderLine::query()
                    ->join('sales_orders', 'sales_orders.id', '=', 'sales_order_lines.sales_order_id')
                    ->whereNotIn('sales_orders.status', ['Invoiced', 'Cancelled', 'Closed', 'Void', 'Credit'])
                    ->whereNotExists(function ($q) {
                        $q->selectRaw('1')
                            ->from('invoices')
                            ->whereColumn('invoices.sales_order_id', 'sales_orders.id');
                    })
                    ->whereNotNull('sales_order_lines.item_id')
                    ->distinct()
                    ->pluck('sales_order_lines.item_id')
            )
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return;
        }

        $inventory = app(InventoryService::class);
        foreach (array_chunk($ids, 200) as $chunk) {
            $inventory->syncAllocatedQty($chunk);
        }
    }

    public function down(): void
    {
        // One-way data repair; cannot restore prior incorrect allocated_qty.
    }
};
