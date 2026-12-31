<?php

declare(strict_types=1);

namespace App\Integrations\Registry;

use App\Contracts\Verification\EWayBillRegistryInterface;

class MockEWayBillRegistry implements EWayBillRegistryInterface
{
    public function lookup(string $ewayBillNumber, string $correlationId): array
    {
        return [
            'ewayBillNumber' => $ewayBillNumber,
            'status' => 'VALID',
            'vehicleNumber' => null,
            'validFrom' => null,
            'validUntil' => null,
            'source' => 'MOCK',
            'fetchedAt' => now()->toIso8601String(),
        ];
    }
}
