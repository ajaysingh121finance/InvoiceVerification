<?php

namespace Tests\Feature;

use App\Contracts\Verification\EWayBillRegistryInterface;
use App\Integrations\Registry\MockEWayBillRegistry;
use App\Models\Tenant;
use App\Services\Verification\EWayBillService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EWayBillServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_eway_bill_lookup_uses_live_then_cache(): void
    {
        $tenant = Tenant::create([
            'public_id' => (string) Str::uuid(),
            'code' => 'EWAY-TENANT',
            'name' => 'E-way Tenant',
            'status' => 'ACTIVE',
        ]);

        $this->app->instance(EWayBillRegistryInterface::class, new MockEWayBillRegistry);
        $service = app(EWayBillService::class);

        $live = $service->lookup($tenant->id, '123456789012', (string) Str::uuid());
        $cached = $service->lookup($tenant->id, '123456789012', (string) Str::uuid());

        $this->assertSame('LIVE', $live['source']);
        $this->assertSame('CACHE', $cached['source']);
        $this->assertSame('VALID', $live['status']);
        $this->assertDatabaseCount('ewaybill_registry_cache', 1);
        $this->assertDatabaseHas('ewaybill_api_logs', ['tenant_id' => $tenant->id, 'source' => 'LIVE']);
        $this->assertDatabaseHas('ewaybill_api_logs', ['tenant_id' => $tenant->id, 'source' => 'CACHE']);
    }

    public function test_eway_bill_number_must_be_exactly_12_digits(): void
    {
        $this->app->instance(EWayBillRegistryInterface::class, new MockEWayBillRegistry);
        $service = app(EWayBillService::class);

        $this->assertSame('123456789012', $service->normaliseNumber('1234-5678-9012'));
        $this->assertNull($service->normaliseNumber('12345678901'));
    }
}
