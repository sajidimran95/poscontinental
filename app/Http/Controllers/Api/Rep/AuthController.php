<?php

namespace App\Http\Controllers\Api\Rep;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\SalesAppApi\FieldMap;
use App\Support\SalesAppApi\Mappers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Sales rep login (system user — same users as Sales Rep dropdown).
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $user = User::query()
            ->with('role:id,name,label')
            ->where('email', $data['email'])
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid email or password.'],
            ]);
        }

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

        if (! FieldMap::enabled()) {
            return ApiResponse::error('Sales App API is disabled on this site.', 503);
        }

        $tokenName = $data['device_name'] ?? 'sales-rep-mobile';
        $token = $user->createToken($tokenName)->plainTextToken;

        return ApiResponse::success([
            'token' => $token,
            'token_type' => 'Bearer',
            'api' => FieldMap::name(),
            'api_version' => FieldMap::version(),
            'user' => Mappers::user($user),
        ], 'Login successful.');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->load('role:id,name,label', 'site:id,code,name');

        return ApiResponse::success([
            'user' => Mappers::user($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return ApiResponse::success(null, 'Logged out.');
    }
}
