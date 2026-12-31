<?php

declare(strict_types=1);

namespace App\Contracts\Verification;

interface EWayBillRegistryInterface
{
    public function lookup(string $ewayBillNumber, string $correlationId): array;
}
