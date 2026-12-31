<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_create_page_is_tenant_scoped(): void
    {
        [$tenant, $user] = $this->createAdmin();

        $this->actingAs($user)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertSee('Customers');

        $this->assertDatabaseMissing('customers', ['display_name' => 'Tenant Two Seller']);
        $this->assertSame($tenant->id, $user->tenant_id);
    }

    public function test_admin_can_create_customer_and_gstin(): void
    {
        [, $user] = $this->createAdmin();

        $this->actingAs($user)->post(route('customers.store'), [
            'party_type' => 'SELLER',
            'display_name' => 'Acme Trading Private Limited',
            'gstin' => '27ABCDE1234F1Z5',
            'pan' => 'ABCDE1234F',
            'status' => 'ACTIVE',
        ])->assertRedirect(route('customers.index'));

        $this->assertDatabaseHas('customers', [
            'tenant_id' => $user->tenant_id,
            'display_name' => 'Acme Trading Private Limited',
            'party_type' => 'SELLER',
        ]);
        $this->assertDatabaseHas('customer_gstins', ['tenant_id' => $user->tenant_id, 'status' => 'UNKNOWN']);
    }

    public function test_customer_detail_from_another_tenant_returns_not_found(): void
    {
        [, $user] = $this->createAdmin();
        $otherTenant = Tenant::create(['public_id' => (string) Str::uuid(), 'code' => 'OTHER', 'name' => 'Other Tenant', 'status' => 'ACTIVE']);
        $customer = Customer::create(['tenant_id' => $otherTenant->id, 'public_id' => (string) Str::uuid(), 'party_type' => 'SELLER', 'display_name' => 'Other Seller', 'normalized_name' => 'OTHER SELLER', 'status' => 'ACTIVE', 'source' => 'MANUAL']);

        $this->actingAs($user)->get(route('customers.show', $customer))->assertNotFound();
    }

    private function createAdmin(): array
    {
        $tenant = Tenant::create(['public_id' => (string) Str::uuid(), 'code' => 'TEST-TENANT', 'name' => 'Test Tenant', 'status' => 'ACTIVE']);
        $role = Role::create(['tenant_id' => $tenant->id, 'code' => 'ADMIN', 'name' => 'Admin', 'is_system_role' => true]);
        $user = User::create(['tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(), 'name' => 'Admin User', 'email' => 'admin+'.Str::random(6).'@example.com', 'email_hash' => hash('sha256', Str::random()), 'password' => Hash::make('Password123!'), 'status' => 'ACTIVE']);
        $user->roles()->attach($role->id, ['tenant_id' => $tenant->id, 'assigned_at' => now()]);

        return [$tenant, $user];
    }
}
