<?php

declare(strict_types=1);

namespace App\Services\Verification;

use App\Contracts\Verification\EWayBillRegistryInterface;
use App\Models\EWayBillRegistryCache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class EWayBillService
{
    public function __construct(private readonly EWayBillRegistryInterface $registry) {}

    public function lookup(int $tenantId, string $ewayBillNumber, string $correlationId, ?int $requestId = null): array
    {
        $number = $this->normaliseNumber($ewayBillNumber);
        if ($number === null) {
            throw new \InvalidArgumentException('E-way Bill number must contain exactly 12 digits');
        }

        $hash = hash('sha256', $number);
        $cache = EWayBillRegistryCache::where('eway_bill_number_hash', $hash)
            ->where('expires_at', '>', now())
            ->first();

        if ($cache) {
            $this->recordLog($tenantId, $number, $correlationId, $requestId, 'CACHE', 'SUCCESS', null);

            return [
                'source' => 'CACHE',
                'status' => $cache->status,
                'payload' => $cache->registry_payload_json ?? [],
                'fetched_at' => $cache->fetched_at?->toIso8601String(),
            ];
        }

        try {
            $startedAt = hrtime(true);
            $payload = $this->registry->lookup($number, $correlationId);
            $latency = (int) ((hrtime(true) - $startedAt) / 1_000_000);
            $status = strtoupper((string) ($payload['status'] ?? 'UNABLE_TO_VERIFY'));
            $expiresAt = now()->addDays((int) config('verification.ewaybill_cache_days', 7));

            $cache = EWayBillRegistryCache::updateOrCreate(
                ['eway_bill_number_hash' => $hash],
                [
                    'eway_bill_number_encrypted' => bin2hex($number),
                    'status' => $status,
                    'registry_payload_json' => $payload,
                    'source' => 'LIVE',
                    'fetched_at' => now(),
                    'cached_at' => now(),
                    'expires_at' => $expiresAt,
                    'last_live_failure_at' => null,
                ],
            );

            $this->recordLog($tenantId, $number, $correlationId, $requestId, 'LIVE', $status, null, $latency);

            return [
                'source' => 'LIVE',
                'status' => $status,
                'payload' => $payload,
                'fetched_at' => $cache->fetched_at?->toIso8601String(),
            ];
        } catch (RuntimeException|\Throwable $exception) {
            $this->recordLog($tenantId, $number, $correlationId, $requestId, 'LIVE', 'FAILURE', $exception::class);

            throw new RuntimeException('E-way Bill API lookup failed', 0, $exception);
        }
    }

    public function normaliseNumber(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $number = preg_replace('/[^0-9]/', '', (string) $value);

        return preg_match('/^[0-9]{12}$/', $number) === 1 ? $number : null;
    }

    private function recordLog(
        int $tenantId,
        string $ewayBillNumber,
        string $correlationId,
        ?int $requestId,
        string $source,
        string $status,
        ?string $failureCode,
        ?int $latencyMs = null,
    ): void {
        DB::table('ewaybill_api_logs')->insert([
            'tenant_id' => $tenantId,
            'verification_request_id' => $requestId,
            'eway_bill_number_hash' => hash('sha256', $ewayBillNumber),
            'provider' => 'EWAYBILL_API',
            'source' => $source,
            'response_status' => $status === 'FAILURE' ? 500 : null,
            'failure_code' => $failureCode,
            'latency_ms' => $latencyMs,
            'fetched_at' => $status === 'FAILURE' ? null : now(),
            'executed_at' => now(),
            'correlation_id' => $correlationId,
            'created_at' => now(),
        ]);
    }
}
