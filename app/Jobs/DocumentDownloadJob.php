<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Support\Facades\Log;

class DocumentDownloadJob extends FoundationJob
{
    public function __construct(public int $tenantId, public int $documentId, public string $correlationId)
    {
        $this->onQueue('document-download');
    }

    public function handle(): void
    {
        Log::info('Document download job started', [
            'tenant_id' => $this->tenantId,
            'document_id' => $this->documentId,
            'correlation_id' => $this->correlationId,
        ]);
    }
}
