<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ApiAuthenticationMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('X-API-Key') ?: $request->bearerToken();
        if (! $apiKey) {
            return response()->json(['success' => false, 'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'API credentials are required']], 401);
        }

        $fingerprint = hash('sha256', $apiKey);
        $credential = DB::table('tenant_api_credentials')
            ->join('tenant_integrations', 'tenant_integrations.id', '=', 'tenant_api_credentials.tenant_integration_id')
            ->where('tenant_api_credentials.public_key_fingerprint', $fingerprint)
            ->where('tenant_api_credentials.status', 'ACTIVE')
            ->whereNull('tenant_api_credentials.revoked_at')
            ->where(function ($query) {
                $query->whereNull('tenant_api_credentials.expires_at')
                    ->orWhere('tenant_api_credentials.expires_at', '>', now());
            })
            ->select('tenant_api_credentials.*', 'tenant_integrations.tenant_id', 'tenant_integrations.id as integration_id')
            ->first();

        if (! $credential) {
            return response()->json(['success' => false, 'error' => ['code' => 'INVALID_API_KEY', 'message' => 'API key is invalid or expired']], 401);
        }

        $request->attributes->set('tenant_id', (int) $credential->tenant_id);
        $request->attributes->set('integration_id', (int) $credential->integration_id);

        return $next($request);
    }
}
