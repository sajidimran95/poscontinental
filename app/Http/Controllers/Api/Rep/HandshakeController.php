<?php

namespace App\Http\Controllers\Api\Rep;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\SalesAppApi\FieldMap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public probe so the Sales App can confirm a domain has an active API.
 *
 * App enters ONLY the site domain (e.g. https://poscontinentalwholesale.test).
 * JapsPOS Sales App validates with: GET {domain}/api/v1/ping
 * (requires data.api === "japspos-mobile")
 */
class HandshakeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return $this->payload($request, forJapsApp: false);
    }

    /**
     * JapsPOS Sales App domain check — GET /api/v1/ping
     */
    public function ping(Request $request): JsonResponse
    {
        return $this->payload($request, forJapsApp: true);
    }

    protected function payload(Request $request, bool $forJapsApp): JsonResponse
    {
        if (! FieldMap::enabled()) {
            return ApiResponse::error('Sales App API is disabled on this site.', 503);
        }

        $domain = rtrim($request->getSchemeAndHttpHost(), '/');
        $base = $domain.FieldMap::basePath();

        return ApiResponse::success([
            // Sales App accepts domain when api === "japspos-mobile"
            'app_name' => config('app.name', 'JAPS POS'),
            'api' => 'japspos-mobile',
            'api_version' => FieldMap::version(),
            'version' => FieldMap::version(),
            'active' => true,
            'setup' => 'domain_only',
            'domain' => $domain,
            'flavor' => 'continental',
            'api_path' => $forJapsApp ? '/api/v1' : FieldMap::basePath(),
            'rep_api_path' => FieldMap::basePath(),
            'base_url' => $domain,
            'rep_base_url' => $base,
            'server_time' => now()->toIso8601String(),
            'apps' => ['sale'],
            'contract' => [
                'login' => 'POST /login',
                'me' => 'GET /me',
                'customers' => 'GET /customers',
                'catalog_items' => 'GET /catalog/items',
                'sales_orders' => 'GET|POST /sales-orders',
            ],
            'note' => 'Enter site domain only. App uses GET /api/v1/ping to activate.',
        ], $forJapsApp ? 'Server reachable.' : 'Sales App API is active.');
    }
}
