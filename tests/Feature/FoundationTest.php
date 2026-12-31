<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_is_available(): void
    {
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_password_login_requires_otp_before_session(): void
    {
        $tenant = Tenant::create([
            'public_id' => (string) Str::uuid(),
            'code' => 'TEST-TENANT',
            'name' => 'Test Tenant',
            'status' => 'ACTIVE',
        ]);

        $user = User::create([
            'tenant_id' => $tenant->id,
            'public_id' => (string) Str::uuid(),
            'name' => 'Test User',
            'email' => 'test@example.com',
            'email_hash' => hash('sha256', 'test@example.com'),
            'password' => Hash::make('StrongPassword123!'),
            'status' => 'ACTIVE',
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'StrongPassword123!'])
            ->assertRedirect(route('otp.form'));

        $this->assertTrue(session()->has('otp_user_id'));
        $this->assertGuest();
    }

    public function test_api_requires_authentication_and_tenant_context(): void
    {
        $this->postJson('/api/v1/lms/verification-requests', [])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_lms_request_is_tenant_scoped_and_idempotent(): void
    {
        $tenant = Tenant::create(['public_id' => (string) Str::uuid(), 'code' => 'API-TENANT', 'name' => 'API Tenant', 'status' => 'ACTIVE']);
        $apiKey = 'test-api-key';
        $integrationId = DB::table('tenant_integrations')->insertGetId([
            'tenant_id' => $tenant->id,
            'integration_type' => 'LMS',
            'provider_code' => 'TEST_LMS',
            'name' => 'Test LMS',
            'status' => 'ACTIVE',
            'environment' => 'testing',
            'priority' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_api_credentials')->insert([
            'tenant_id' => $tenant->id,
            'tenant_integration_id' => $integrationId,
            'credential_type' => 'API_KEY',
            'name' => 'Test key',
            'public_key_fingerprint' => hash('sha256', $apiKey),
            'status' => 'ACTIVE',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Queue::fake();

        $payload = [
            'lmsRequestId' => 'REQ-1001',
            'invoiceNumber' => 'INV-1001',
            'invoiceAmount' => '1000.00',
            'documents' => [['role' => 'INVOICE', 'bucket' => 'secure-bucket', 'key' => 'tenants/'.$tenant->id.'/invoice.pdf', 'sha256' => str_repeat('a', 64)]],
        ];

        $first = $this->withHeader('X-API-Key', $apiKey)
            ->withHeader('Idempotency-Key', 'idem-1001')
            ->postJson('/api/v1/lms/verification-requests', $payload);

        $first->assertAccepted()->assertJsonPath('success', true);

        $this->assertDatabaseHas('verification_idempotency_keys', ['tenant_id' => $tenant->id, 'integration_id' => $integrationId]);

        $second = $this->withHeader('X-API-Key', $apiKey)
            ->withHeader('Idempotency-Key', 'idem-1001')
            ->postJson('/api/v1/lms/verification-requests', $payload);

        $second->assertAccepted()->assertJsonPath('data.idempotentReplay', true);
        $this->assertDatabaseCount('verification_requests', 1);
    }

    public function test_seeded_admin_password_is_valid_and_account_is_active(): void
    {
        $this->seed();

        $user = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertTrue(Hash::check('ChangeMe123!', $user->password));
        $this->assertSame('ACTIVE', $user->status);
        $this->assertTrue($user->hasRole('ADMIN'));
    }
}
