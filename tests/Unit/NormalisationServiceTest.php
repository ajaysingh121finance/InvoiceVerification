<?php

namespace Tests\Unit;

use App\Services\Verification\NormalisationService;
use PHPUnit\Framework\TestCase;

class NormalisationServiceTest extends TestCase
{
    private NormalisationService $normaliser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->normaliser = new NormalisationService;
    }

    public function test_invoice_number_normalisation(): void
    {
        $this->assertSame('INV2024001', $this->normaliser->invoiceNumber(' inv-2024/001 '));
    }

    public function test_gstin_and_pan_normalisation(): void
    {
        $this->assertSame('27ABCDE1234F1Z5', $this->normaliser->gstin('27-abcdE-1234f1z5'));
        $this->assertSame('ABCDE1234F', $this->normaliser->pan('abcde 1234 f'));
    }

    public function test_amount_vehicle_hsn_and_pin_normalisation(): void
    {
        $this->assertSame('1000.2500', $this->normaliser->amount('1000.25'));
        $this->assertSame('MH12AB1234', $this->normaliser->vehicleNumber('mh 12 ab-1234'));
        $this->assertSame('847130', $this->normaliser->hsn('8471-30'));
        $this->assertSame('400001', $this->normaliser->pinCode('400 001'));
    }

    public function test_name_and_date_normalisation(): void
    {
        $this->assertSame('A B C PRIVATE LIMITED', $this->normaliser->name('A.B.C Private Limited'));
        $this->assertSame('2026-12-28', $this->normaliser->date('28-12-2026'));
        $this->assertGreaterThanOrEqual(95, $this->normaliser->nameSimilarity('ABC PRIVATE LIMITED', 'ABC PRIVATE LIMITED'));
    }
}
