<?php

declare(strict_types=1);

namespace App\Contracts\Verification;

interface EWayBillOcrInterface
{
    public function extract(string $bucket, string $key, string $checksum, string $correlationId): array;
}
