<?php

namespace Tests\Feature;

use App\Enums\VerificationStatus;
use App\Verification\DecisionEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class VerificationDecisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_stp_when_only_info_or_pass_results_exist(): void
    {
        [$tenantId, $requestId, $runId] = $this->createDecisionRecords();
        $result = app(DecisionEngine::class)->decide($tenantId, $requestId, $runId, [
            ['status' => 'PASS', 'severity' => 'HARD_STOP', 'reasonCode' => 'PASS'],
            ['status' => 'PASS', 'severity' => 'REVIEW', 'reasonCode' => 'PASS'],
            ['status' => 'FAIL', 'severity' => 'INFO', 'reasonCode' => 'INFO_ONLY'],
        ]);
        $this->assertSame(VerificationStatus::STP_VERIFIED->value, $result);
    }

    public function test_confirmed_registry_inactive_is_rejected(): void
    {
        [$tenantId, $requestId, $runId] = $this->createDecisionRecords();
        $result = app(DecisionEngine::class)->decide($tenantId, $requestId, $runId, [
            ['status' => 'FAIL', 'severity' => 'HARD_STOP', 'reasonCode' => 'REGISTRY_INACTIVE'],
        ]);
        $this->assertSame(VerificationStatus::REJECTED->value, $result);
    }

    public function test_review_or_ocr_hard_stop_failure_routes_to_manual(): void
    {
        [$tenantId, $requestId, $runId] = $this->createDecisionRecords();
        $result = app(DecisionEngine::class)->decide($tenantId, $requestId, $runId, [
            ['status' => 'FAIL', 'severity' => 'HARD_STOP', 'reasonCode' => 'INVOICE_NUMBER_MISMATCH'],
        ]);
        $this->assertSame(VerificationStatus::PENDING_MANUAL_VERIFICATION->value, $result);
    }

    private function createDecisionRecords(): array
    {
        $tenantId = DB::table('tenants')->insertGetId(['public_id' => (string) Str::uuid(), 'code' => 'DECISION', 'name' => 'Decision Tenant', 'status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now()]);
        $integrationId = DB::table('tenant_integrations')->insertGetId(['tenant_id' => $tenantId, 'integration_type' => 'LMS', 'provider_code' => 'TEST', 'name' => 'Test', 'status' => 'ACTIVE', 'environment' => 'testing', 'priority' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $ruleSetId = DB::table('rule_sets')->insertGetId(['tenant_id' => $tenantId, 'code' => 'TEST', 'name' => 'Test', 'scope_type' => 'TENANT', 'status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now()]);
        $snapshot = json_encode(['parameters' => []]);
        $ruleVersionId = DB::table('rule_set_versions')->insertGetId(['tenant_id' => $tenantId, 'rule_set_id' => $ruleSetId, 'version_number' => 1, 'status' => 'PUBLISHED', 'effective_at' => now(), 'immutable_payload_hash' => hash('sha256', $snapshot), 'configuration_snapshot_json' => $snapshot, 'created_at' => now()]);
        $requestId = DB::table('verification_requests')->insertGetId(['tenant_id' => $tenantId, 'public_id' => (string) Str::uuid(), 'integration_id' => $integrationId, 'lms_request_id' => 'REQ-'.$tenantId, 'status' => 'BRE_PROCESSING', 'rule_set_version_id' => $ruleVersionId, 'received_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $runId = DB::table('verification_runs')->insertGetId(['tenant_id' => $tenantId, 'verification_request_id' => $requestId, 'attempt_number' => 1, 'rule_set_version_id' => $ruleVersionId, 'status' => 'PROCESSING', 'source_snapshot_hash' => str_repeat('a', 64), 'rule_snapshot_hash' => str_repeat('b', 64), 'correlation_id' => (string) Str::uuid(), 'started_at' => now(), 'created_at' => now()]);

        return [$tenantId, $requestId, $runId];
    }
}
