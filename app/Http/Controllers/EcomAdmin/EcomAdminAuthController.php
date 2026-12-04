<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureEcomAdmin;
use App\Models\User;
use App\Support\Store\StoreContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EcomAdminAuthController extends Controller
{
    public function showLogin()
    {
        $user = Auth::guard('web')->user();
        if ($user instanceof User && $user->is_active && EnsureEcomAdmin::allowed($user)) {
            return redirect()->route('ecom.admin.dashboard');
        }

        return view('ecom-admin.auth.login', ['shop' => StoreContext::shopInfo()]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|string|email|max:191',
            'password' => 'required|string|max:191',
        ]);

        $key = 'ecom-admin-login|'.Str::lower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Too many login attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        $email = Str::lower(trim($data['email']));
        $storeCompanyId = StoreContext::companyId();

        // Same staff accounts as the POS. The store company's account wins when an email exists in several companies.
        $candidates = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('is_active', true)
            ->get()
            ->sortBy(fn (User $u) => (int) $u->company_id === $storeCompanyId ? 0 : 1)
            ->values();

        $user = $candidates->first(fn (User $u) => Hash::check($data['password'], (string) $u->password));

        if (! $user) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        if (! EnsureEcomAdmin::allowed($user)) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['email' => 'This account does not have access to the ecommerce admin.']);
        }

        RateLimiter::clear($key);
        // Own session cookie (see EcomAdminSession): this does not sign the user in to the POS.
        Auth::guard('web')->login($user->load(['company', 'site', 'role']));
        Auth::guard('web')->logoutOtherDevices($data['password']);
        $request->session()->regenerate();
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }
        session([
            'password_hash_'.Auth::getDefaultDriver() => Auth::guard('web')->user()->getAuthPassword(),
            'company_id' => $user->company_id,
            'site_id' => $user->site_id,
            'company_name' => $user->company?->name,
            'site_code' => $user->site?->code,
        ]);

        // Only follow a remembered URL inside this panel.
        $intended = (string) $request->session()->get('url.intended', '');
        $path = '/'.ltrim((string) parse_url($intended, PHP_URL_PATH), '/');
        if ($intended !== '' && str_starts_with($path, '/ecom/admin')) {
            $request->session()->forget('url.intended');
        } else {
            $intended = route('ecom.admin.dashboard');
        }

        return redirect()->to($intended);
    }

    public function logout(Request $request)
    {
        // Ends only the ecom admin session; the POS session (own cookie) is not touched.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('ecom.admin.login')->with('status', 'You have been signed out.');
    }
}
