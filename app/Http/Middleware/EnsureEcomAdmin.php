<?php

namespace App\Http\Middleware;

use App\Models\EcomProductSetting;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ecommerce admin (/ecom/admin): the POS admin is the ecommerce admin. Same POS user
 * account and session (web guard), no separate role or permission. POS routes are untouched.
 */
class EnsureEcomAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return redirect()->guest(route('ecom.admin.login'));
        }

        if (! $user->is_active) {
            Auth::guard('web')->logout();

            return redirect()->route('ecom.admin.login')->with('error', 'Your user account is inactive.');
        }

        if (! static::allowed($user)) {
            return response()->view('ecom-admin.auth.denied', ['user' => $user], 403);
        }

        if (! EcomProductSetting::onlineOnlyReady()) {
            return response()->view('ecom-admin.auth.setup', ['user' => $user], 503);
        }

        return $next($request);
    }

    public static function allowed(User $user): bool
    {
        return $user->isAdmin();
    }
}
