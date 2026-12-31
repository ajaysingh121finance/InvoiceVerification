<?php

declare(strict_types=1);

namespace App\Services\Verification;

use Carbon\CarbonImmutable;
use Throwable;

class NormalisationService
{
    public function invoiceNumber(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $normalised = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value)));

        return $normalised !== '' ? $normalised : null;
    }

    public function date(mixed $value): ?string
    {
        if (! is_string($value) && ! $value instanceof \DateTimeInterface) {
            return null;
        }
        try {
            return CarbonImmutable::parse((string) $value)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    public function amount(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }
        $number = (string) round((float) $value, 4, PHP_ROUND_HALF_UP);

        return number_format((float) $number, 4, '.', '');
    }

    public function gstin(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $gstin = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value)) ?? '') ?? '';

        return preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][0-9A-Z]Z[0-9A-Z]$/', $gstin) === 1 ? $gstin : null;
    }

    public function pan(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $pan = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value)) ?? '') ?? '';

        return preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan) === 1 ? $pan : null;
    }

    public function vehicleNumber(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $vehicle = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value)) ?? '') ?? '';

        return $vehicle !== '' ? $vehicle : null;
    }

    public function hsn(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }
        $hsn = preg_replace('/[^0-9]/', '', (string) $value);

        return $hsn !== '' ? $hsn : null;
    }

    public function pinCode(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }
        $pin = preg_replace('/[^0-9]/', '', (string) $value);

        return preg_match('/^[1-9][0-9]{5}$/', $pin) === 1 ? $pin : null;
    }

    public function name(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $name = preg_replace('/[^A-Z0-9 ]/', ' ', strtoupper(trim($value)));
        $name = preg_replace('/\s+/', ' ', $name ?? '');

        return trim($name) !== '' ? trim($name) : null;
    }

    public function nameSimilarity(string $left, string $right): float
    {
        similar_text($this->name($left) ?? '', $this->name($right) ?? '', $percent);

        return (float) $percent;
    }
}
