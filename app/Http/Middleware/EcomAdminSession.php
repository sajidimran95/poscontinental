<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Symfony\Component\HttpFoundation\Response;

/**
 * Own session for the ecommerce admin (/ecom/admin), separate from the POS.
 *
 * The /ecom/admin routes skip the shared "web" middleware group and run the same
 * cookie / session / CSRF steps here, but with their own session cookie. So signing in
 * or out of the POS never signs the ecom admin in or out, and the other way round.
 */
class EcomAdminSession
{
    public const COOKIE = 'ecom_admin_session';

    public function handle(Request $request, Closure $next): Response
    {
        app('session')->driver()->setName(static::COOKIE);
        // Never sign in from the POS "remember me" cookie: the ecom admin has its own login.
        $request->cookies->remove(\Illuminate\Support\Facades\Auth::guard('web')->getRecallerName());
        // POS services (stock adjust etc.) record auth()->id(): make sure that is the admin user.
        \Illuminate\Support\Facades\Auth::shouldUse('web');

        return (new Pipeline(app()))
            ->send($request)
            ->through(static::stack())
            ->then($next);
    }

    /** @return list<class-string> */
    public static function stack(): array
    {
        $csrf = class_exists(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class)
            ? \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class
            : \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class;

        return [
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            $csrf,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ];
    }
}
