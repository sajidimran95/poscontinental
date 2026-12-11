<?php

namespace App\Http\Controllers\Api\SaleV1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\SalesAppApi\FieldMap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * JapsPOS Sales App auth paths: /api/v1/sale/auth/*
 * Maps onto Continental sales_rep users + Sanctum (site fields unchanged).
 */
class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        if (! FieldMap::enabled()) {
            return ApiResponse::error('Sales App API is disabled on this site.', 503);
        }

        $data = $request->validate([
            'username' => 'required|string|max:191',
            'password' => 'required|string|max:191',
            'device_name' => 'nullable|string|max:191',
        ]);

        $login = trim($data['username']);
        $throttleKey = 'sale-v1-login|'.mb_strtolower($login).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'username' => ["Too many login attempts. Try again in {$seconds} seconds."],
            ])->status(429);
        }

        $user = User::query()
            ->with(['role:id,name,label', 'company', 'site:id,code,name'])
            ->where(function ($q) use ($login) {
                $q->where('email', $login)->orWhere('username', $login);
            })
            ->first();

        if (! $user || ! Hash::check($data['password'], (string) $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            return ApiResponse::error('Invalid username or password.', 401);
        }
        RateLimiter::clear($throttleKey);

        if (isset($user->is_active) && ! $user->is_active) {
            return ApiResponse::error('User account is inactive. Ask your admin to activate the account.', 403);
        }

        if (! $user->company_id) {
            return ApiResponse::error('User is not assigned to a company.', 403);
        }

        if (! $user->isSalesRep()) {
            return ApiResponse::error(
                'Only Sales Representative users can log into this app. Admin must create your user with role Sales Rep.',
                403
            );
        }

        $tokenName = $data['device_name'] ?? 'japspos-sales-app';
        $plain = $user->createToken($tokenName)->plainTextToken;

        return ApiResponse::success([
            'token' => $plain,
            'token_type' => 'Bearer',
            'expires_at' => null,
            'user' => $this->userPayload($user),
            'business' => $this->businessPayload($user),
        ], 'Logged in.');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->load(['role:id,name,label', 'company', 'site:id,code,name']);

        return ApiResponse::success([
            'user' => $this->userPayload($user),
            'business' => $this->businessPayload($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return ApiResponse::success(null, 'Logged out.');
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()?->tokens()?->delete();

        return ApiResponse::success(null, 'Logged out from all devices.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function userPayload(User $user): array
    {
        $roleLabel = $user->role?->label ?: $user->role?->name ?: 'Sales Rep';
        if (stripos($roleLabel, 'sales') !== false) {
            $roleLabel = 'Sales Rep';
        }

        $parts = preg_split('/\s+/', trim((string) $user->name), 2) ?: [];
        $first = $parts[0] ?? (string) $user->name;
        $last = $parts[1] ?? '';

        return [
            'id' => $user->id,
            'username' => $user->username ?: $user->email,
            'surname' => null,
            'first_name' => $first,
            'last_name' => $last,
            'full_name' => $user->name,
            'email' => $user->email,
            'contact_number' => null,
            'language' => 'en',
            'role' => $roleLabel,
            'permissions' => [
                'edit_order_price' => true,
                'order_update' => true,
                'order_delete' => true,
                'customer_list' => true,
                'customer_create' => false,
                'expense_list' => false,
                'expense_add' => false,
                'stock_transfer_create' => false,
                'attendance' => false,
                // Sales app menus / order-line editors follow these flags.
                'team_chat' => $user->isSalesRep() || $user->canAccessFeature('team.chat', 'view'),
                'order_line_message' => true,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function businessPayload(User $user): array
    {
        $company = $user->company;

        return [
            'id' => $company?->id ?? (int) $user->company_id,
            'name' => $company?->name ?? config('app.name'),
            'logo' => null,
            'time_zone' => config('app.timezone'),
            'date_format' => 'm/d/Y',
            'time_format' => '24',
            'currency_precision' => 2,
            'quantity_precision' => 2,
            'currency' => [
                'id' => 1,
                'code' => 'USD',
                'symbol' => '$',
                'thousand_separator' => ',',
                'decimal_separator' => '.',
                'symbol_placement' => 'before',
            ],
        ];
    }
}
