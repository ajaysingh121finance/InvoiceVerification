<?php

declare(strict_types=1);

namespace App\Integrations\Ocr;

use App\Contracts\Verification\EWayBillOcrInterface;
use RuntimeException;

class ConfiguredEWayBillOcr implements EWayBillOcrInterface
{
    public function extract(string $bucket, string $key, string $checksum, string $correlationId): array
    {
        if (! config('services.ewaybill_ocr.endpoint') || ! config('services.ewaybill_ocr.secret_arn')) {
            throw new RuntimeException('E-way bill OCR integration is not configured');
        }

        throw new RuntimeException('E-way bill OCR vendor implementation is not supplied; configure a provider adapter');
    }
}
