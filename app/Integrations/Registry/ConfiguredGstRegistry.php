<?php

declare(strict_types=1);

namespace App\Integrations\Registry;

use App\Contracts\Verification\GstRegistryInterface;
use RuntimeException;

class ConfiguredGstRegistry implements GstRegistryInterface
{
    public function liveLookup(string $gstin, string $correlationId): array
    {
        if (! config('services.gstn.endpoint') || ! config('services.gstn.secret_arn')) {
            throw new RuntimeException('GSTN integration is not configured');
        }
        throw new RuntimeException('GSTN vendor implementation is not supplied; configure a provider adapter');
    }
}
