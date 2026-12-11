<?php

namespace App\Services\Rep;

use App\Models\Customer;
use App\Models\Item;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\SalesOrderRevision;
use App\Services\InventoryService;
use App\Services\InvoiceReturnService;
use App\Support\ItemPricing;
use App\Support\StockPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateSalesOrderFromRep
{
    /**
     * Create a Sales Order in New status (same as desk order entry).
     *
     * @param  array{
     *     lines: list<array{item_code:string,qty_ordered:float|int|string,price?:float|int|string|null,uom?:string|null,line_message?:string|null}>,
     *     required_date?:string|null,
     *     customer_po_no?:string|null,
     *     reference_no?:string|null,
     *     comments?:string|null,
     * }  $payload
     */
    public function handle(User $rep, Customer $customer, array $payload): SalesOrder
    {
        SalesRepScope::assertCompanyCustomer($rep, $customer);

        return DB::transaction(function () use ($rep, $customer, $payload) {
            $order = SalesOrder::query()->create(array_merge([
                'company_id' => $rep->company_id,
                'order_number' => SalesOrder::nextNumber((int) $rep->company_id),
                'status' => 'New',
                'priority' => 'Normal',
                'customer_id' => $customer->id,
                'order_date' => now()->toDateString(),
                'required_date' => $payload['required_date'] ?? now()->toDateString(),
                'reference_no' => $payload['reference_no'] ?? null,
                'sales_rep_id' => $rep->id,
                'created_by' => $rep->id,
                'subtotal' => 0,
                'total' => 0,
            ], $this->headerFromPayload($rep, $customer, $payload)));

            $this->attachLines($rep, $customer, $order, $payload['lines']);
            $this->syncAllocatedForOrder($order);

            return $order->fresh(['lines', 'customer', 'salesRep', 'invoice']);
        });
    }

    public function rebuild(User $rep, SalesOrder $order, Customer $customer, array $payload): SalesOrder
    {
        SalesRepScope::assertOrderAccess($rep, $order);
        SalesRepScope::assertCompanyCustomer($rep, $customer);
        abort_unless($order->status === 'New' && ! $order->invoice()->exists(), 403, 'This order cannot be edited.');

        return DB::transaction(function () use ($rep, $customer, $order, $payload) {
            // Lock the order so two saves (double tap / two devices) cannot rebuild it at once.
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($order->status === 'New' && ! $order->invoice()->exists(), 403, 'This order cannot be edited.');

            $oldTotal = (float) $order->total;
            $oldLines = $this->snapshotLines($order);
            $previousItemIds = $order->lines()->pluck('item_id')->filter()->map(fn ($id) => (int) $id)->all();

            $order->lines()->delete();
            // Clear stale allocation before stock checks on the replacement lines.
            if ($previousItemIds !== []) {
                app(InventoryService::class)->syncAllocatedQty($previousItemIds);
            }

            $order->update(array_merge([
                'customer_id' => $customer->id,
            ], $this->headerFromPayload($rep, $customer, $payload)));

            $this->attachLines($rep, $customer, $order, $payload['lines']);
            $this->syncAllocatedForOrder($order, $previousItemIds);
            $this->recordRevision($rep, $order, $oldTotal, $oldLines, $payload['revision_source'] ?? 'sales_web');

            return $order->fresh(['lines', 'customer', 'salesRep', 'invoice']);
        });
    }

    /** @param  list<int>  $extraItemIds */
    private function syncAllocatedForOrder(SalesOrder $order, array $extraItemIds = []): void
    {
        $itemIds = $order->lines()->pluck('item_id')
            ->merge($extraItemIds)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        app(InventoryService::class)->syncAllocatedQty($itemIds);
    }

    private function headerFromPayload(User $rep, Customer $customer, array $payload): array
    {
        $customer->loadMissing('shippingAddresses');
        $addrId = (int) ($payload['ship_to_address_id'] ?? -1);
        $ship = null;
        if ($addrId > 0) {
            $ship = $customer->shippingAddresses->firstWhere('id', $addrId);
        } elseif ($addrId < 0) {
            $ship = $customer->shippingAddresses->firstWhere('is_primary', true)
                ?? $customer->shippingAddresses->first();
        }

        $billName = $customer->company_name ?: $customer->contact;
        $billPhone = $customer->telephone ?: $customer->mobile;

        $fromShip = $ship ? [
            'ship_to_address_id' => $ship->id,
            'ship_to_name' => $ship->name ?: $billName,
            'ship_to_phone' => $ship->telephone ?: $billPhone,
            'ship_to_address' => $ship->address,
            'ship_to_city' => $ship->city,
            'ship_to_state' => $ship->state,
            'ship_to_zip' => $ship->zip,
        ] : [
            'ship_to_address_id' => null,
            'ship_to_name' => $billName,
            'ship_to_phone' => $billPhone,
            'ship_to_address' => $customer->address,
            'ship_to_city' => $customer->city,
            'ship_to_state' => $customer->state,
            'ship_to_zip' => $customer->zip_code,
        ];

        foreach (['ship_to_name', 'ship_to_phone', 'ship_to_address', 'ship_to_city', 'ship_to_state', 'ship_to_zip'] as $key) {
            if (filled($payload[$key] ?? null)) {
                $fromShip[$key] = $payload[$key];
            }
        }

        return array_merge($fromShip, [
            'bill_to_name' => $billName,
            'bill_to_phone' => $billPhone,
            'bill_to_address' => $customer->address,
            'bill_to_city' => $customer->city,
            'bill_to_state' => $customer->state,
            'bill_to_zip' => $customer->zip_code,
            'comments' => $payload['comments'] ?? null,
            'ship_from_site_id' => $payload['ship_from_site_id'] ?? $rep->site_id,
            'ship_via_id' => $payload['ship_via_id'] ?? null,
            'payment_term_id' => $payload['payment_term_id'] ?? $customer->payment_term_id,
            'route_id' => $payload['route_id'] ?? $customer->delivery_route_id,
            'ship_date' => $payload['ship_date'] ?? null,
            'order_type' => $payload['order_type'] ?? 'Sales Order',
            'order_source' => $payload['order_source'] ?? SalesOrder::SOURCE_SALES,
        ]);
    }

    /**
     * @param  list<array{item_code:string,qty_ordered:float|int|string,price?:float|int|string|null}>  $lines
     */
    private function attachLines(User $rep, Customer $customer, SalesOrder $order, array $lines): void
    {
        $neededByItem = [];
        $resolved = [];

        // One query for all lines (large app orders did one query per line and
        // could time out, which made reps resubmit).
        $codes = array_values(array_unique(array_map(fn ($l) => (string) $l['item_code'], $lines)));
        $itemsByCode = Item::query()
            ->with(['prices', 'taxSchedule'])
            ->where('company_id', $rep->company_id)
            ->whereIn('item_code', $codes)
            ->where('is_inactive', false)
            ->where('can_sell', true)
            ->get()
            ->keyBy(fn (Item $it) => (string) $it->item_code);

        foreach (array_values($lines) as $i => $line) {
            $item = $itemsByCode->get((string) $line['item_code']);

            if (! $item) {
                throw ValidationException::withMessages([
                    'lines' => ["Item code {$line['item_code']} was not found or cannot be sold."],
                ]);
            }

            $qty = (float) $line['qty_ordered'];
            // Negative qty = customer return line (same as the desk "RETURN ITEM" lines):
            // it lowers allocation now and puts stock back when the order is invoiced.
            if (abs($qty) < 0.0001) {
                throw ValidationException::withMessages([
                    'lines' => ['Quantity cannot be zero for '.$item->item_code.'.'],
                ]);
            }

            $neededByItem[$item->id] = ($neededByItem[$item->id] ?? 0) + $qty;
            $resolved[] = ['item' => $item, 'qty' => $qty, 'line' => $line, 'i' => $i];
        }

        foreach ($neededByItem as $itemId => $needed) {
            /** @var Item $locked */
            $locked = Item::query()->lockForUpdate()->findOrFail($itemId);
            $available = (float) $locked->available_quantity;
            $err = StockPolicy::orderQtyError($locked, $needed, $available, $rep->company);
            if ($err) {
                throw ValidationException::withMessages([
                    'lines' => [$err],
                ]);
            }
        }

        $subtotal = 0.0;
        $weightedTax = 0.0;
        foreach ($resolved as $row) {
            /** @var Item $item */
            $item = $row['item'];
            $qty = $row['qty'];
            $line = $row['line'];
            $uom = filled($line['uom'] ?? null) ? (string) $line['uom'] : ($item->unit_of_measure ?: null);
            $price = array_key_exists('price', $line) && $line['price'] !== null && $line['price'] !== ''
                ? (float) $line['price']
                : ItemPricing::resolve($item, $customer->price_level_id ? (int) $customer->price_level_id : null, $uom);

            $lineTotal = round($qty * $price, 4);
            $subtotal += $lineTotal;
            $rate = (float) ($item->taxSchedule?->rate ?? 0);
            $weightedTax += $lineTotal * ($rate / 100);

            $order->lines()->create([
                'item_id' => $item->id,
                'item_code' => $item->item_code,
                'description' => $item->description,
                'uom' => $uom,
                'qty_ordered' => $qty,
                'price' => $price,
                'discount' => 0,
                'line_message' => filled($line['line_message'] ?? null)
                    ? mb_substr((string) $line['line_message'], 0, 255)
                    : ($qty < 0 ? InvoiceReturnService::RETURN_NOTE : null),
                'instructions' => filled($line['instructions'] ?? null) ? mb_substr((string) $line['instructions'], 0, 255) : null,
                'line_total' => $lineTotal,
                'line_no' => $row['i'] + 1,
            ]);
        }

        $tax = round($weightedTax, 2);
        $order->update([
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => $subtotal + $tax,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function snapshotLines(SalesOrder $order): array
    {
        return $order->lines()->orderBy('line_no')->get()->map(fn ($l) => [
            'item_id' => (int) $l->item_id,
            'item_code' => (string) $l->item_code,
            'description' => (string) $l->description,
            'qty' => (float) $l->qty_ordered,
            'price' => (float) $l->price,
            'line_message' => $l->line_message,
            'instructions' => $l->instructions,
        ])->values()->all();
    }

    /**
     * Keep an edit history row (old vs new lines + per-item qty changes).
     * Skipped silently when the revisions table is not migrated yet.
     *
     * @param  list<array<string, mixed>>  $oldLines
     */
    private function recordRevision(User $rep, SalesOrder $order, float $oldTotal, array $oldLines, string $source): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('sales_order_revisions')) {
            return;
        }

        $order->unsetRelation('lines');
        $newLines = $this->snapshotLines($order);
        $sum = function (array $rows): array {
            $out = [];
            foreach ($rows as $r) {
                $out[$r['item_code']] = ($out[$r['item_code']] ?? 0) + (float) $r['qty'];
            }

            return $out;
        };
        $old = $sum($oldLines);
        $new = $sum($newLines);
        $changes = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $code) {
            $from = round((float) ($old[$code] ?? 0), 4);
            $to = round((float) ($new[$code] ?? 0), 4);
            if (abs($from - $to) < 0.0001) {
                continue;
            }
            $changes[] = [
                'item_code' => (string) $code,
                'from' => $from,
                'to' => $to,
                'action' => $from == 0.0 ? 'added' : ($to == 0.0 ? 'removed' : 'qty_changed'),
            ];
        }

        SalesOrderRevision::query()->create([
            'company_id' => (int) $order->company_id,
            'sales_order_id' => (int) $order->id,
            'user_id' => (int) $rep->id,
            'source' => $source,
            'old_total' => $oldTotal,
            'new_total' => (float) $order->fresh()->total,
            'old_lines' => $oldLines,
            'new_lines' => $newLines,
            'changes' => $changes,
        ]);
    }
}
