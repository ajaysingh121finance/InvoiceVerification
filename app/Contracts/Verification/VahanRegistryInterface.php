<?php

declare(strict_types=1);

namespace App\Contracts\Verification;

interface VahanRegistryInterface
{
    public function lookup(string $vehicleNumber, string $correlationId): array;
}
