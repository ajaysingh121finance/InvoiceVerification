<?php

declare(strict_types=1);

namespace App\Integrations\Registry;

use App\Contracts\Verification\VahanRegistryInterface;
use RuntimeException;

class ConfiguredVahanRegistry implements VahanRegistryInterface
{
    public function lookup(string $vehicleNumber, string $correlationId): array
    {
        if (! config('services.vahan.endpoint') || ! config('services.vahan.secret_arn')) {
            throw new RuntimeException('Vahan integration is not configured');
        }
        throw new RuntimeException('Vahan vendor implementation is not supplied; configure a provider adapter');
    }
}
