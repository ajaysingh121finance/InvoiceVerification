<?php

declare(strict_types=1);

namespace App\Contracts\Verification;

interface GstRegistryInterface
{
    public function liveLookup(string $gstin, string $correlationId): array;
}
