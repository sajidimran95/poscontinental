<?php

namespace App\Support\EcomAdmin;

/**
 * Online fulfilment status kept in ecom_order_meta.ecom_status (ecommerce only).
 * The POS sales order status is shown next to it, read-only.
 */
class EcomOrderStatus
{
    public const ALL = [
        'placed' => 'New / Received',
        'confirmed' => 'Confirmed',
        'processing' => 'Processing',
        'ready' => 'Packed / Ready',
        'shipped' => 'Out for delivery',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
    ];

    /** Text the customer sees on the order tracking timeline. */
    public const CUSTOMER_TEXT = [
        'placed' => 'Order received',
        'confirmed' => 'Order confirmed',
        'processing' => 'We are preparing your order',
        'ready' => 'Your order is packed and ready',
        'shipped' => 'Your order is out for delivery',
        'delivered' => 'Order delivered',
        'cancelled' => 'Order cancelled',
    ];

    public static function normalize(?string $status): string
    {
        $status = strtolower(trim((string) $status));

        return array_key_exists($status, self::ALL) ? $status : 'placed';
    }

    public static function label(?string $status): string
    {
        return self::ALL[static::normalize($status)];
    }

    /** CSS tone for the status pill. */
    public static function tone(?string $status): string
    {
        return match (static::normalize($status)) {
            'placed' => 'blue',
            'confirmed', 'processing' => 'gold',
            'ready', 'shipped' => 'navy',
            'delivered' => 'green',
            'cancelled' => 'red',
        };
    }

    /**
     * Customer may still change the order online only while staff have not started on it
     * (an order the admin cancelled, packed or shipped is locked).
     */
    public static function customerCanEdit(?string $status): bool
    {
        return in_array(static::normalize($status), ['placed', 'confirmed'], true);
    }

    /** Badge on the customer's track page: the online status wins once staff moved it on. */
    public static function customerBadge(?string $status, bool $invoiced, ?string $posStatus): string
    {
        $status = static::normalize($status);

        return match (true) {
            $status === 'cancelled' => 'Cancelled',
            in_array($status, ['ready', 'shipped', 'delivered'], true) => self::ALL[$status],
            $invoiced => 'Invoiced',
            in_array($status, ['confirmed', 'processing'], true) => self::ALL[$status],
            default => ($posStatus === null || $posStatus === '' || strtoupper($posStatus) === 'NEW') ? 'Received' : $posStatus,
        };
    }

    /** Statuses that still need work (dashboard "open orders"). */
    public static function open(): array
    {
        return ['placed', 'confirmed', 'processing', 'ready', 'shipped'];
    }
}
