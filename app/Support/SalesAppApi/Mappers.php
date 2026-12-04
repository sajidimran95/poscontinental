<?php

namespace App\Support\SalesAppApi;

use App\Models\Customer;
use App\Models\Item;
use App\Models\SalesOrder;
use App\Models\User;
use App\Support\ItemPricing;
use Illuminate\Http\Request;

/**
 * Fixed Sales App JSON shapes. Local column names come only from FieldMap.
 */
class Mappers
{
    /**
     * @return array<string, mixed>
     */
    public static function user(User $user): array
    {
        $user->loadMissing('role:id,name,label', 'site:id,code,name');

        return [
            'id' => FieldMap::get($user, 'user', 'id'),
            'name' => FieldMap::get($user, 'user', 'name'),
            'email' => FieldMap::get($user, 'user', 'email'),
            'username' => FieldMap::get($user, 'user', 'username'),
            'company_id' => FieldMap::get($user, 'user', 'company_id'),
            'site_id' => FieldMap::get($user, 'user', 'site_id'),
            'role' => $user->role ? [
                'id' => $user->role->id,
                'name' => $user->role->name,
                'label' => $user->role->label,
            ] : null,
            'site' => $user->site ? [
                'id' => $user->site->id,
                'code' => $user->site->code,
                'name' => $user->site->name,
            ] : null,
            'is_sales_rep' => $user->isSalesRep(),
            'is_admin' => $user->isAdmin(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function customer(Customer $customer): array
    {
        $lastOrder = FieldMap::get($customer, 'customer', 'last_order_on');
        $since = FieldMap::get($customer, 'customer', 'customer_since');

        $payload = [
            'id' => FieldMap::get($customer, 'customer', 'id'),
            'customer_id' => FieldMap::get($customer, 'customer', 'customer_id'),
            'company_name' => FieldMap::get($customer, 'customer', 'company_name'),
            'contact' => FieldMap::get($customer, 'customer', 'contact'),
            'telephone' => FieldMap::get($customer, 'customer', 'telephone'),
            'mobile' => FieldMap::get($customer, 'customer', 'mobile'),
            'email' => FieldMap::get($customer, 'customer', 'email'),
            'address' => FieldMap::get($customer, 'customer', 'address'),
            'city' => FieldMap::get($customer, 'customer', 'city'),
            'state' => FieldMap::get($customer, 'customer', 'state'),
            'zip_code' => FieldMap::get($customer, 'customer', 'zip_code'),
            'country' => FieldMap::get($customer, 'customer', 'country'),
            'is_inactive' => (bool) FieldMap::get($customer, 'customer', 'is_inactive'),
            'price_level_id' => FieldMap::get($customer, 'customer', 'price_level_id'),
            'balance' => (float) FieldMap::get($customer, 'customer', 'balance', 0),
            'credit_limit' => (float) FieldMap::get($customer, 'customer', 'credit_limit', 0),
            'available_credit' => (float) $customer->available_credit,
            'messages_alerts' => FieldMap::get($customer, 'customer', 'messages_alerts'),
            'payment_term_id' => FieldMap::get($customer, 'customer', 'payment_term_id'),
            'sales_rep_id' => FieldMap::get($customer, 'customer', 'sales_rep_id'),
            'last_order_on' => self::dateString($lastOrder),
            'customer_since' => self::dateString($since),
        ];

        if ($customer->relationLoaded('priceLevel')) {
            $payload['price_level'] = $customer->priceLevel ? [
                'id' => $customer->priceLevel->id,
                'name' => $customer->priceLevel->name ?? null,
            ] : null;
        }

        return $payload;
    }

    protected static function dateString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            return $value;
        }

        return optional($value)->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    public static function item(Item $item, Request $request): array
    {
        $priceLevelId = $request->attributes->get('rep_price_level_id');
        $priceLevelId = $priceLevelId !== null ? (int) $priceLevelId : null;

        $uom = FieldMap::get($item, 'item', 'unit_of_measure');
        $unitPrice = ItemPricing::resolve($item, $priceLevelId, $uom);
        $thumb = FieldMap::get($item, 'item', 'thumbnail_path');
        $image = FieldMap::get($item, 'item', 'image_path');

        $payload = [
            'id' => FieldMap::get($item, 'item', 'id'),
            'item_code' => FieldMap::get($item, 'item', 'item_code'),
            'description' => FieldMap::get($item, 'item', 'description'),
            'extended_description' => FieldMap::get($item, 'item', 'extended_description'),
            'unit_of_measure' => $uom,
            'brand' => FieldMap::get($item, 'item', 'brand'),
            'list_price' => (float) FieldMap::get($item, 'item', 'list_price', 0),
            'unit_price' => $unitPrice,
            'available_qty' => (float) FieldMap::get($item, 'item', 'available_qty', 0),
            'is_new' => (bool) $item->isNew(),
            'primary_upc' => FieldMap::get($item, 'item', 'primary_upc'),
            'department_id' => FieldMap::get($item, 'item', 'department_id'),
            'category_id' => FieldMap::get($item, 'item', 'category_id'),
            'subcategory_id' => FieldMap::get($item, 'item', 'subcategory_id'),
            'thumbnail_url' => filled($thumb)
                ? url('/media/'.$thumb)
                : (filled($image) ? url('/media/'.$image) : null),
        ];

        if ($item->relationLoaded('department')) {
            $payload['department'] = $item->department ? [
                'id' => $item->department->id,
                'code' => $item->department->code,
                'name' => $item->department->name,
            ] : null;
        }

        if ($item->relationLoaded('category')) {
            $payload['category'] = $item->category ? [
                'id' => $item->category->id,
                'code' => $item->category->code,
                'name' => $item->category->name,
            ] : null;
        }

        if ($item->relationLoaded('subcategory')) {
            $payload['subcategory'] = $item->subcategory ? [
                'id' => $item->subcategory->id,
                'code' => $item->subcategory->code,
                'name' => $item->subcategory->name,
            ] : null;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public static function order(SalesOrder $order): array
    {
        $orderDate = FieldMap::get($order, 'order', 'order_date');
        $requiredDate = FieldMap::get($order, 'order', 'required_date');
        $createdAt = FieldMap::get($order, 'order', 'created_at');
        $updatedAt = FieldMap::get($order, 'order', 'updated_at');

        $payload = [
            'id' => FieldMap::get($order, 'order', 'id'),
            'order_number' => FieldMap::get($order, 'order', 'order_number'),
            'order_type' => FieldMap::get($order, 'order', 'order_type'),
            'status' => FieldMap::get($order, 'order', 'status'),
            'priority' => FieldMap::get($order, 'order', 'priority'),
            'order_date' => self::dateString($orderDate),
            'required_date' => self::dateString($requiredDate),
            'customer_po_no' => FieldMap::get($order, 'order', 'customer_po_no'),
            'reference_no' => FieldMap::get($order, 'order', 'reference_no'),
            'comments' => FieldMap::get($order, 'order', 'comments'),
            'customer_id' => FieldMap::get($order, 'order', 'customer_id'),
            'sales_rep_id' => FieldMap::get($order, 'order', 'sales_rep_id'),
            'subtotal' => (float) FieldMap::get($order, 'order', 'subtotal', 0),
            'trade_discount' => (float) FieldMap::get($order, 'order', 'trade_discount', 0),
            'freight' => (float) FieldMap::get($order, 'order', 'freight', 0),
            'tax' => (float) FieldMap::get($order, 'order', 'tax', 0),
            'total' => (float) FieldMap::get($order, 'order', 'total', 0),
            'created_at' => optional($createdAt)?->toIso8601String(),
            'updated_at' => optional($updatedAt)?->toIso8601String(),
        ];

        if ($order->relationLoaded('customer')) {
            $payload['customer'] = $order->customer ? [
                'id' => $order->customer->id,
                'customer_id' => FieldMap::get($order->customer, 'customer', 'customer_id'),
                'company_name' => FieldMap::get($order->customer, 'customer', 'company_name'),
            ] : null;
        }

        if ($order->relationLoaded('salesRep')) {
            $payload['sales_rep'] = $order->salesRep ? [
                'id' => $order->salesRep->id,
                'name' => $order->salesRep->name,
            ] : null;
        }

        if ($order->relationLoaded('lines')) {
            $payload['lines'] = $order->lines->map(fn ($line) => self::orderLine($line))->values();
        }

        return $payload;
    }

    /**
     * @param  \App\Models\SalesOrderLine|\Illuminate\Database\Eloquent\Model  $line
     * @return array<string, mixed>
     */
    public static function orderLine($line): array
    {
        return [
            'id' => FieldMap::get($line, 'order_line', 'id'),
            'line_no' => FieldMap::get($line, 'order_line', 'line_no'),
            'item_id' => FieldMap::get($line, 'order_line', 'item_id'),
            'item_code' => FieldMap::get($line, 'order_line', 'item_code'),
            'description' => FieldMap::get($line, 'order_line', 'description'),
            'uom' => FieldMap::get($line, 'order_line', 'uom'),
            'qty_ordered' => (float) FieldMap::get($line, 'order_line', 'qty_ordered', 0),
            'qty_shipped' => (float) FieldMap::get($line, 'order_line', 'qty_shipped', 0),
            'price' => (float) FieldMap::get($line, 'order_line', 'price', 0),
            'discount' => (float) FieldMap::get($line, 'order_line', 'discount', 0),
            'line_total' => (float) FieldMap::get($line, 'order_line', 'line_total', 0),
            'line_message' => FieldMap::get($line, 'order_line', 'line_message'),
        ];
    }
}
