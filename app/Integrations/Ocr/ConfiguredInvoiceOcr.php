<?php

declare(strict_types=1);

namespace App\Integrations\Ocr;

use App\Contracts\Verification\InvoiceOcrInterface;
use RuntimeException;

class ConfiguredInvoiceOcr implements InvoiceOcrInterface
{
    public function extract(string $bucket, string $key, string $checksum, string $correlationId): array
    {
        if (! config('services.invoice_ocr.endpoint') || ! config('services.invoice_ocr.secret_arn')) {
            throw new RuntimeException('Invoice OCR integration is not configured');
        }

        throw new RuntimeException('Invoice OCR vendor implementation is not supplied; configure a provider adapter');
    }
}
