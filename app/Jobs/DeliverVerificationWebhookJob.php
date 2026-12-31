<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class DeliverVerificationWebhookJob extends FoundationJob
{
    public function __construct(public int $tenantId, public int $deliveryId, public string $correlationId)
    {
        $this->onQueue('webhook-delivery');
    }

    public function handle(): void
    {
        $delivery = DB::table('verification_webhook_deliveries')->where('tenant_id', $this->tenantId)->where('id', $this->deliveryId)->first();
        if (! $delivery || $delivery->status === 'DELIVERED') {
            return;
        }

        $configuration = DB::table('webhook_configurations')->where('tenant_id', $this->tenantId)->where('enabled', true)->first();
        if (! $configuration) {
            DB::table('verification_webhook_deliveries')->where('id', $this->deliveryId)->update(['status' => 'FAILED', 'last_error_code' => 'WEBHOOK_NOT_CONFIGURED', 'updated_at' => now()]);

            return;
        }

        $endpoint = null;
        if ($configuration->endpoint_url_encrypted) {
            $decoded = hex2bin($configuration->endpoint_url_encrypted);
            $endpoint = is_string($decoded) ? $decoded : null;
        }

        if (! $endpoint) {
            DB::table('verification_webhook_deliveries')->where('id', $this->deliveryId)->update(['status' => 'FAILED', 'last_error_code' => 'WEBHOOK_ENDPOINT_MISSING', 'updated_at' => now()]);

            return;
        }

        $payload = json_decode((string) $delivery->payload_json, true) ?: [];
        $attempt = ((int) $delivery->attempt_count) + 1;
        $signature = 'pending-signature-manager';

        try {
            $response = Http::timeout((int) $configuration->timeout_ms / 1000)->retry(0)->withHeaders([
                'X-Correlation-ID' => $this->correlationId,
                'X-Webhook-Event-ID' => $delivery->event_id,
                'X-Webhook-Signature' => $signature,
            ])->post($endpoint, $payload);

            DB::table('verification_webhook_deliveries')->where('id', $this->deliveryId)->update([
                'attempt_count' => $attempt,
                'status' => $response->successful() ? 'DELIVERED' : 'QUEUED',
                'delivered_at' => $response->successful() ? now() : null,
                'next_attempt_at' => $response->successful() ? null : now()->addMinutes(min(60, 2 ** min($attempt, 6))),
                'last_error_code' => $response->successful() ? null : 'HTTP_'.$response->status(),
                'updated_at' => now(),
            ]);

            if (! $response->successful() && $attempt >= (int) $configuration->max_attempts) {
                DB::table('verification_webhook_deliveries')->where('id', $this->deliveryId)->update(['status' => 'FAILED', 'updated_at' => now()]);
            }

            if (! $response->successful() && $attempt < (int) $configuration->max_attempts) {
                throw new \RuntimeException('Webhook HTTP '.$response->status());
            }
        } catch (\Throwable $exception) {
            DB::table('verification_webhook_deliveries')->where('id', $this->deliveryId)->update([
                'attempt_count' => $attempt,
                'status' => 'QUEUED',
                'next_attempt_at' => now()->addMinutes(min(60, 2 ** min($attempt, 6))),
                'last_error_code' => 'WEBHOOK_DELIVERY_ERROR',
                'updated_at' => now(),
            ]);
            throw $exception;
        }
    }
}
