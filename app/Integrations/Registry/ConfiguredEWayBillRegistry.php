<?php

declare(strict_types=1);

namespace App\Integrations\Registry;

use App\Contracts\Verification\EWayBillRegistryInterface;
use RuntimeException;

class ConfiguredEWayBillRegistry implements EWayBillRegistryInterface
{
    public function lookup(string $ewayBillNumber, string $correlationId): array
    {
        if (! config('services.ewaybill_api.endpoint') || ! config('services.ewaybill_api.secret_arn')) {
            throw new RuntimeException('E-way Bill API integration is not configured');
        }

        throw new RuntimeException('E-way Bill API vendor implementation is not supplied; configure a provider-specific contract adapter');
    }
}
