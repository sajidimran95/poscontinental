<?php

namespace App\Support\Store;

use App\Models\Customer;
use App\Models\CustomerGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

/**
 * Online store "group login": an owner signs in once with the customer group's login ID and
 * password, then switches between the group's stores. The customer guard is always logged in
 * as the selected store, so cart, prices, addresses and checkout work exactly like a normal
 * store login; this class only remembers which group the session belongs to.
 */
class StoreGroupSession
{
    public const SESSION_KEY = 'ecom_customer_group_id';

    public const REMEMBER_SESSION_KEY = 'ecom_customer_group_remember';

    /** Store the group login signed in as, so another login in the same browser is not taken for the group. */
    public const STORE_SESSION_KEY = 'ecom_customer_group_store';

    /** Brings the group back after the session expired but the store login was remembered. */
    public const COOKIE = 'ecom_customer_group';

    private const COOKIE_MINUTES = 60 * 24 * 60;

    /** Group of this session, only while it is active and the logged-in store still belongs to it. */
    public static function group(): ?CustomerGroup
    {
        $groupId = (int) session(self::SESSION_KEY);
        if ($groupId <= 0) {
            return null;
        }

        $customer = StoreContext::customer();
        if (! $customer || (int) $customer->customer_group_id !== $groupId) {
            return null;
        }

        return self::activeGroup($groupId);
    }

    /** True when this store login came through the group login of the store's own group. */
    public static function covers(Customer $customer): bool
    {
        $group = self::group();

        return $group !== null && (int) $customer->customer_group_id === (int) $group->id;
    }

    /**
     * Stores the group can order for (active customers), sorted by name.
     *
     * @return Collection<int, Customer>
     */
    public static function stores(CustomerGroup $group): Collection
    {
        $key = 'ecom.customer_group_stores.'.$group->id;
        $attrs = request()->attributes;
        if (! $attrs->has($key)) {
            $attrs->set($key, $group->stores()->get([
                'id', 'company_id', 'customer_group_id', 'customer_id', 'company_name', 'contact', 'city', 'state', 'is_inactive',
            ]));
        }

        return $attrs->get($key);
    }

    /** Store opened right after the group signs in: the one used last, else the first by name. */
    public static function defaultStore(CustomerGroup $group): ?Customer
    {
        if ($group->last_customer_id) {
            $last = $group->stores()->whereKey($group->last_customer_id)->first();
            if ($last) {
                return $last;
            }
        }

        return $group->stores()->first();
    }

    /** Call right after Auth::guard('customer')->login($store) for a group login or a store switch. */
    public static function start(CustomerGroup $group, bool $remember): void
    {
        session([
            self::SESSION_KEY => (int) $group->id,
            self::REMEMBER_SESSION_KEY => $remember,
            self::STORE_SESSION_KEY => (int) StoreContext::customer()?->id,
        ]);

        if ($remember) {
            Cookie::queue(self::COOKIE, $group->id.'|'.self::signature($group), self::COOKIE_MINUTES);
        } else {
            Cookie::queue(Cookie::forget(self::COOKIE));
        }
    }

    public static function forget(): void
    {
        session()->forget([self::SESSION_KEY, self::REMEMBER_SESSION_KEY, self::STORE_SESSION_KEY]);
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    public static function remembers(): bool
    {
        return (bool) session(self::REMEMBER_SESSION_KEY);
    }

    /**
     * Runs at the start of every store request:
     *  - the group login ends (store signed out) when the group was turned off or deleted;
     *  - when the current store was removed from the group or made inactive, the owner continues
     *    with another store of the group (signed out when none is left);
     *  - a remembered group login whose session expired gets its group back, and is signed out
     *    when that group no longer works (turned off, deleted or its password changed), so the
     *    remembered store login does not outlive the group login that opened it.
     *
     * Returns true when the group was signed out (the caller sends them to the login page).
     */
    public static function sync(Request $request): bool
    {
        $customer = StoreContext::customer();
        $session = $request->session();
        $groupId = (int) $session->get(self::SESSION_KEY);

        if (! $customer) {
            if ($groupId > 0) {
                self::forget();
            }

            return false;
        }

        if ($groupId > 0) {
            $storeId = (int) $session->get(self::STORE_SESSION_KEY);
            if ($storeId > 0 && $storeId !== (int) $customer->id) {
                // Someone signed in as another customer in this browser: that login is not the group's.
                self::forget();

                return false;
            }
            $group = self::activeGroup($groupId);
        } else {
            $cookie = (string) $request->cookie(self::COOKIE, '');
            if ($cookie === '') {
                return false;
            }
            if (! Auth::guard('customer')->viaRemember()) {
                // Signed in another way: the cookie is left over from an older group login.
                self::forget();

                return false;
            }

            // The session expired and "remember me" signed the store back in: bring its group back too.
            [$id, $signature] = array_pad(explode('|', $cookie, 2), 2, '');
            $group = ctype_digit($id) ? self::activeGroup((int) $id) : null;
            if ($group && ! hash_equals(self::signature($group), $signature)) {
                $group = null; // the group password was changed since
            }
            if ($group) {
                $session->put([
                    self::SESSION_KEY => (int) $group->id,
                    self::REMEMBER_SESSION_KEY => true,
                    self::STORE_SESSION_KEY => (int) $customer->id,
                ]);
            }
        }

        if (! $group) {
            self::signOut($request, 'Your group login has ended. Please sign in again.');

            return true;
        }

        // The store was removed from the group or made inactive: continue with another store of the group.
        $leftGroup = (int) $customer->customer_group_id !== (int) $group->id;
        if ($leftGroup || $customer->is_inactive) {
            $next = self::defaultStore($group);
            if (! $next) {
                self::signOut($request, 'Your group has no active stores. Please contact us.');

                return true;
            }
            Auth::guard('customer')->login($next, self::remembers());
            $session->put(self::STORE_SESSION_KEY, (int) $next->id);
            $group->forceFill(['last_customer_id' => $next->id])->save();
            $session->flash('error', $customer->displayName()
                .($leftGroup ? ' is no longer part of your group.' : ' is no longer active.')
                .' Now ordering for '.$next->displayName().'.');
        }

        return false;
    }

    private static function signOut(Request $request, string $message): void
    {
        Auth::guard('customer')->logout();
        self::forget();
        $request->session()->flash('error', $message);
    }

    /**
     * Header switcher data, null when this is not a group login.
     *
     * @return array{name: string, current_id: int, stores: list<array{id: int, label: string}>}|null
     */
    public static function viewData(): ?array
    {
        $group = self::group();
        if (! $group) {
            return null;
        }

        return [
            'name' => (string) $group->name,
            'current_id' => (int) StoreContext::customer()?->id,
            'stores' => self::stores($group)
                ->map(fn (Customer $store) => ['id' => (int) $store->id, 'label' => self::storeLabel($store)])
                ->values()
                ->all(),
        ];
    }

    public static function storeLabel(Customer $store): string
    {
        $place = implode(', ', array_filter([trim((string) $store->city), trim((string) $store->state)]));

        return $store->displayName().($place !== '' ? ' — '.$place : '').' ('.$store->customer_id.')';
    }

    private static function activeGroup(int $groupId): ?CustomerGroup
    {
        $key = 'ecom.customer_group.'.$groupId;
        $attrs = request()->attributes;
        if (! $attrs->has($key)) {
            $attrs->set($key, CustomerGroup::query()
                ->whereKey($groupId)
                ->where('company_id', StoreContext::companyId())
                ->where('is_active', true)
                ->first());
        }

        return $attrs->get($key);
    }

    /** Changes when the group password changes, which ends remembered group logins. */
    private static function signature(CustomerGroup $group): string
    {
        return hash_hmac('sha256', $group->id.'|'.$group->password, (string) config('app.key'));
    }
}
