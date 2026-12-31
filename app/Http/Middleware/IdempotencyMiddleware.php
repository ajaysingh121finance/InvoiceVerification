<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') && ! $request->isMethod('PATCH')) {
            return $next($request);
        }

        $key = $request->header('Idempotency-Key');
        if (! $key) {
            return response()->json(['success' => false, 'error' => ['code' => 'IDEMPOTENCY_KEY_REQUIRED', 'message' => 'Idempotency-Key header is required']], 422);
        }

        $tenantId = (int) $request->attributes->get('tenant_id');
        $integrationId = (int) $request->attributes->get('integration_id');
        $keyHash = hash('sha256', $key);
        $payloadHash = hash('sha256', $request->getContent());

        $existing = DB::table('verification_idempotency_keys')
            ->where('tenant_id', $tenantId)
            ->where('integration_id', $integrationId)
            ->where('idempotency_key_hash', $keyHash)
            ->where('expires_at', '>', now())
            ->first();

        if ($existing) {
            if (! hash_equals($existing->canonical_payload_hash, $payloadHash)) {
                return response()->json(['success' => false, 'error' => ['code' => 'IDEMPOTENCY_PAYLOAD_MISMATCH', 'message' => 'The idempotency key was reused with a different payload']], 409);
            }

            $requestRecord = DB::table('verification_requests')->find($existing->verification_request_id);

            return response()->json([
                'success' => true,
                'data' => [
                    'requestId' => $requestRecord ? $requestRecord->public_id : null,
                    'status' => $requestRecord ? $requestRecord->status : 'RECEIVED',
                    'idempotentReplay' => true,
                ],
            ], (int) $existing->response_status);
        }

        $request->attributes->set('idempotency_key_hash', $keyHash);
        $request->attributes->set('canonical_payload_hash', $payloadHash);

        return $next($request);
    }
}
