<?php

declare(strict_types=1);

namespace App\Services\Verification;

use App\Contracts\Verification\GstRegistryInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class GstAdapter
{
    public function __construct(private readonly GstRegistryInterface $registry) {}

    public function lookup(int $tenantId, string $gstin, string $correlationId, ?int $requestId = null): array
    {
        $hash = hash('sha256', $gstin);
        $cache = DB::table('gstin_registry_cache')->where('gstin_hash', $hash)->first();

        if ($cache && isset($cache->expires_at) && strtotime($cache->expires_at) > time()) {
            $this->recordUsage($tenantId, $gstin, 'CACHE', $correlationId, $requestId);

            return [
                'source' => 'CACHE',
                'status' => $cache->status,
                'payload' => json_decode((string) $cache->registry_payload_json, true) ?: [],
                'fetched_at' => $cache->fetched_at,
            ];
        }

        try {
            $live = $this->registry->liveLookup($gstin, $correlationId);
            $status = strtoupper((string) ($live['status'] ?? 'UNABLE_TO_VERIFY'));

            if ($status === 'INACTIVE') {
                $confirm = $this->registry->liveLookup($gstin, $correlationId);
                $status = strtoupper((string) ($confirm['status'] ?? 'UNABLE_TO_VERIFY'));
                $live = $confirm;
            }

            $expiresAt = now()->addDays((int) config('verification.gst_cache_days', 7));
            $payloadJson = json_encode($live, JSON_UNESCAPED_SLASHES);

            if ($cache) {
                DB::table('gstin_registry_cache')->where('id', $cache->id)->update([
                    'status' => $status,
                    'registry_payload_json' => $payloadJson,
                    'source' => 'LIVE',
                    'fetched_at' => now(),
                    'cached_at' => now(),
                    'expires_at' => $expiresAt,
                    'refresh_generation' => ((int) $cache->refresh_generation) + 1,
                    'updated_at' => now(),
                ]);
                $cacheId = $cache->id;
            } else {
                $cacheId = DB::table('gstin_registry_cache')->insertGetId([
                    'gstin_hash' => $hash,
                    'normalized_name' => $live['name'] ?? null,
                    'status' => $status,
                    'registry_payload_json' => $payloadJson,
                    'source' => 'LIVE',
                    'fetched_at' => now(),
                    'cached_at' => now(),
                    'expires_at' => $expiresAt,
                    'refresh_generation' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->recordUsage($tenantId, $gstin, 'LIVE', $correlationId, $requestId, $cacheId, $status);

            return ['source' => 'LIVE', 'status' => $status, 'payload' => $live, 'fetched_at' => now()->toIso8601String()];
        } catch (RuntimeException|\Throwable $exception) {
            $this->recordUsage($tenantId, $gstin, 'LIVE', $correlationId, $requestId, $cache ? $cache->id : null, 'FAILURE');
            throw new RuntimeException('GST registry live lookup failed', 0, $exception);
        }
    }

    private function recordUsage(int $tenantId, string $gstin, string $source, string $correlationId, ?int $requestId, ?int $cacheId = null, string $status = 'SUCCESS'): void
    {
        DB::table('gstin_lookup_logs')->insert([
            'tenant_id' => $tenantId,
            'gstin_hash' => hash('sha256', $gstin),
            'cache_id' => $cacheId,
            'source' => $source,
            'status' => $status,
            'live_api_status' => $source === 'LIVE' ? $status : null,
            'correlation_id' => $correlationId,
            'verification_request_id' => $requestId,
            'executed_at' => now(),
            'created_at' => now(),
        ]);

        $date = now()->toDateString();
        $usage = DB::table('gstin_lookup_usage')->where('tenant_id', $tenantId)->where('gstin_hash', hash('sha256', $gstin))->where('billing_date', $date)->first();
        if ($usage) {
            DB::table('gstin_lookup_usage')->where('id', $usage->id)->increment($source === 'CACHE' ? 'cache_hit_count' : 'live_call_count');
        } else {
            DB::table('gstin_lookup_usage')->insert([
                'tenant_id' => $tenantId,
                'gstin_hash' => hash('sha256', $gstin),
                'billing_date' => $date,
                'live_call_count' => $source === 'LIVE' ? 1 : 0,
                'cache_hit_count' => $source === 'CACHE' ? 1 : 0,
                'failure_count' => $status === 'FAILURE' ? 1 : 0,
                'cost_units' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
