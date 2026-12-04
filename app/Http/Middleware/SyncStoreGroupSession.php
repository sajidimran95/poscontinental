<?php

namespace App\Http\Middleware;

use App\Support\Store\StoreContext;
use App\Support\Store\StoreGroupSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Online store: keeps a customer-group login (one login, several stores) valid on every request.
 */
class SyncStoreGroupSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (StoreContext::enabled() && StoreGroupSession::sync($request) && ! $request->expectsJson()) {
            // Signed out because the group was turned off or the store left the group.
            return redirect()->route('ecommerce.login');
        }

        return $next($request);
    }
}
