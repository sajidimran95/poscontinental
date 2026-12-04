<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SalesOrder;
use App\Models\User;
use App\Support\Store\StoreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

abstract class EcomAdminController extends Controller
{
    protected function user(): User
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();

        return $user;
    }

    /** The staff user's company (same company the online store sells for). */
    protected function companyId(): int
    {
        return (int) $this->user()->company_id;
    }

    protected function company(): ?Company
    {
        $store = StoreContext::company();
        if ($store && (int) $store->id === $this->companyId()) {
            return $store;
        }

        return Company::query()->find($this->companyId());
    }

    /**
     * Date range from ?from=&to= (Y-m-d) or a preset (?range=today|7d|30d|month|year).
     *
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    protected function dateRange(?string $from, ?string $to, ?string $range, string $default = '30d'): array
    {
        $parse = function (?string $v): ?Carbon {
            if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                return null;
            }
            try {
                return Carbon::createFromFormat('Y-m-d', $v)->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        };

        $start = $parse($from);
        $end = $parse($to);
        if ($start || $end) {
            $start ??= ($end ?? now())->copy()->subDays(29)->startOfDay();
            $end = ($end ?? now())->copy()->endOfDay();
            if ($start->gt($end)) {
                [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            }

            return [$start, $end, 'custom'];
        }

        $range = in_array($range, ['today', '7d', '30d', '90d', 'month', 'year'], true) ? $range : $default;
        $end = now()->endOfDay();
        $start = match ($range) {
            'today' => now()->startOfDay(),
            '7d' => now()->subDays(6)->startOfDay(),
            '90d' => now()->subDays(89)->startOfDay(),
            'month' => now()->startOfMonth(),
            'year' => now()->startOfYear(),
            default => now()->subDays(29)->startOfDay(),
        };

        return [$start, $end, $range];
    }

    /**
     * Ecommerce orders of this company (POS sales_orders with source "ecommerce"),
     * joined with the online meta row (status, tracking token, email, phone).
     */
    protected function ordersQuery(): Builder
    {
        return SalesOrder::query()
            ->leftJoin('ecom_order_meta as m', 'm.sales_order_id', '=', 'sales_orders.id')
            ->where('sales_orders.company_id', $this->companyId())
            ->where('sales_orders.order_source', SalesOrder::SOURCE_ECOMMERCE)
            ->select('sales_orders.*', 'm.id as meta_id', 'm.ecom_status', 'm.email as meta_email', 'm.phone as meta_phone', 'm.tracking_token');
    }

    /** Orders that count as sales (not cancelled online). */
    protected function salesQuery(): Builder
    {
        return $this->ordersQuery()->where(fn ($q) => $q->whereNull('m.ecom_status')->orWhere('m.ecom_status', '!=', 'cancelled'));
    }

    /** Escape LIKE wildcards in a search term. */
    protected function like(string $term): string
    {
        return '%'.addcslashes($term, '\\%_').'%';
    }
}
