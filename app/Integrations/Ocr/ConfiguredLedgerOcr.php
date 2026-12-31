<?php

declare(strict_types=1);

namespace App\Integrations\Ocr;

use App\Contracts\Verification\LedgerOcrInterface;
use RuntimeException;

class ConfiguredLedgerOcr implements LedgerOcrInterface
{
    public function extract(string $bucket, string $key, string $checksum, string $correlationId): array
    {
        if (! config('services.ledger_ocr.endpoint') || ! config('services.ledger_ocr.secret_arn')) {
            throw new RuntimeException('Ledger OCR integration is not configured');
        }

        throw new RuntimeException('Ledger OCR vendor implementation is not supplied; configure a provider adapter');
    }
}
