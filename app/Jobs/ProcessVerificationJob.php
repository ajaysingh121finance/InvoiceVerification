<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Verification\VerificationOrchestrator;
use Illuminate\Support\Facades\Log;

class ProcessVerificationJob extends FoundationJob
{
    public function __construct(public int $tenantId, public int $requestId, public string $correlationId)
    {
        $this->onQueue('verification');
    }

    public function handle(VerificationOrchestrator $orchestrator): void
    {
        $orchestrator->process($this->tenantId, $this->requestId);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Verification job exhausted retries', [
            'tenant_id' => $this->tenantId,
            'request_id' => $this->requestId,
            'correlation_id' => $this->correlationId,
            'error' => $exception::class,
        ]);
    }
}
