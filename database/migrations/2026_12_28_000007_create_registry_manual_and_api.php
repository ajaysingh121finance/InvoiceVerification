<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gstin_registry_cache', function (Blueprint $table) {
            $table->id();
            $table->char('gstin_hash', 64)->unique();
            $table->binary('gstin_encrypted')->nullable();
            $table->string('normalized_name')->nullable();
            $table->string('status', 32);
            $table->json('registry_payload_json')->nullable();
            $table->binary('registry_payload_encrypted')->nullable();
            $table->string('source', 16)->default('LIVE');
            $table->timestampTz('fetched_at', 6);
            $table->timestampTz('cached_at', 6)->useCurrent();
            $table->timestampTz('expires_at', 6);
            $table->unsignedBigInteger('refresh_generation')->default(1);
            $table->timestampTz('last_live_failure_at', 6)->nullable();
            $table->timestampsTz(6);
            $table->index(['expires_at', 'status']);
        });

        Schema::create('gstin_lookup_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('gstin_hash', 64);
            $table->foreignId('cache_id')->nullable()->constrained('gstin_registry_cache')->nullOnDelete();
            $table->string('source', 16);
            $table->string('status', 32);
            $table->string('live_api_status', 32)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestampTz('fetched_at', 6)->nullable();
            $table->timestampTz('executed_at', 6)->useCurrent();
            $table->char('correlation_id', 36)->nullable();
            $table->foreignId('verification_request_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'gstin_hash', 'executed_at'], 'gst_lookup_history_index');
        });

        Schema::create('gstin_lookup_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('gstin_hash', 64);
            $table->date('billing_date');
            $table->unsignedInteger('live_call_count')->default(0);
            $table->unsignedInteger('cache_hit_count')->default(0);
            $table->unsignedInteger('failure_count')->default(0);
            $table->decimal('cost_units', 19, 4)->default(0);
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'gstin_hash', 'billing_date'], 'tenant_gstin_usage_day_unique');
        });

        Schema::create('vehicle_registry_cache', function (Blueprint $table) {
            $table->id();
            $table->char('vehicle_number_hash', 64)->unique();
            $table->binary('vehicle_number_encrypted')->nullable();
            $table->string('normalized_number', 32);
            $table->string('status', 32);
            $table->json('registry_payload_json')->nullable();
            $table->timestampTz('fetched_at', 6);
            $table->timestampTz('expires_at', 6);
            $table->timestampsTz(6);
        });

        Schema::create('vahan_lookup_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('vehicle_number_hash', 64);
            $table->foreignId('verification_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 16);
            $table->string('status', 32);
            $table->string('failure_code', 64)->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestampTz('fetched_at', 6)->nullable();
            $table->timestampTz('executed_at', 6)->useCurrent();
            $table->char('correlation_id', 36)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'vehicle_number_hash', 'executed_at'], 'vahan_lookup_history_index');
        });

        Schema::create('manual_verification_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_request_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('verification_run_id')->constrained()->restrictOnDelete();
            $table->string('case_type', 32);
            $table->string('status', 64)->default('PENDING_MANUAL_VERIFICATION');
            $table->string('priority', 32)->default('NORMAL');
            $table->timestampTz('opened_at', 6)->useCurrent();
            $table->text('opened_reason')->nullable();
            $table->timestampTz('closed_at', 6)->nullable();
            $table->boolean('first_pair_requires_checker')->default(false);
            $table->timestampsTz(6);
            $table->index(['tenant_id', 'status', 'priority', 'opened_at'], 'manual_case_queue_index');
        });

        Schema::create('manual_verification_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('manual_verification_cases')->cascadeOnDelete();
            $table->foreignId('verifier_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('ASSIGNED');
            $table->timestampTz('assigned_at', 6)->useCurrent();
            $table->timestampTz('unassigned_at', 6)->nullable();
            $table->timestampTz('completed_at', 6)->nullable();
            $table->timestampsTz(6);
        });

        Schema::create('manual_verification_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('manual_verification_cases')->cascadeOnDelete();
            $table->foreignId('verification_run_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 64);
            $table->text('action_reason')->nullable();
            $table->timestampTz('acted_at', 6)->useCurrent();
            $table->char('correlation_id', 36)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
        });

        Schema::create('manual_verification_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('manual_verification_cases')->cascadeOnDelete();
            $table->foreignId('ocr_extracted_field_id')->nullable()->constrained()->nullOnDelete();
            $table->string('field_name', 128);
            $table->binary('old_value_encrypted')->nullable();
            $table->binary('new_value_encrypted')->nullable();
            $table->text('old_normalized_value')->nullable();
            $table->text('new_normalized_value')->nullable();
            $table->boolean('hard_stop_affected')->default(false);
            $table->boolean('requires_checker_signoff')->default(false);
            $table->foreignId('corrected_by')->constrained('users')->restrictOnDelete();
            $table->text('correction_reason');
            $table->timestampTz('corrected_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
        });

        Schema::create('checker_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('manual_verification_cases')->cascadeOnDelete();
            $table->foreignId('action_id')->constrained('manual_verification_actions')->restrictOnDelete();
            $table->foreignId('verifier_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('checker_user_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 32);
            $table->text('reason')->nullable();
            $table->boolean('same_actor_rejected')->default(false);
            $table->timestampTz('decided_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'case_id', 'action_id'], 'case_checker_action_unique');
        });

        Schema::create('api_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('type', 32);
            $table->string('provider', 64);
            $table->string('status', 32)->default('ACTIVE');
            $table->string('environment', 32)->default('production');
            $table->string('base_url_reference', 255)->nullable();
            $table->unsignedInteger('timeout_ms')->default(30000);
            $table->json('retry_policy_json')->nullable();
            $table->unsignedBigInteger('credential_metadata_id')->nullable();
            $table->string('health_status', 32)->default('UNKNOWN');
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'type', 'status']);
        });

        Schema::create('api_credentials_metadata', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_integration_id')->constrained()->cascadeOnDelete();
            $table->string('credential_name', 128);
            $table->string('secret_arn', 255);
            $table->string('secret_version', 128)->nullable();
            $table->string('auth_type', 32);
            $table->char('key_fingerprint', 64)->nullable();
            $table->timestampTz('issued_at', 6)->nullable();
            $table->timestampTz('expires_at', 6)->nullable();
            $table->timestampTz('rotated_at', 6)->nullable();
            $table->timestampTz('revoked_at', 6)->nullable();
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'api_integration_id', 'credential_name'], 'api_integration_credential_unique');
        });

        Schema::create('api_health_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_integration_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->timestampTz('checked_at', 6)->useCurrent();
            $table->json('details_json')->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'api_integration_id', 'checked_at'], 'api_health_history_index');
        });

        Schema::create('api_consumption_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_integration_id')->constrained()->cascadeOnDelete();
            $table->string('operation', 128);
            $table->string('source', 16);
            $table->unsignedInteger('request_count')->default(1);
            $table->decimal('units', 19, 4)->default(0);
            $table->unsignedInteger('success_count')->default(0);
            $table->unsignedInteger('failure_count')->default(0);
            $table->unsignedBigInteger('latency_total_ms')->default(0);
            $table->date('billing_date');
            $table->char('correlation_id', 36)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'api_integration_id', 'billing_date'], 'api_consumption_billing_index');
            $table->index(['tenant_id', 'source', 'billing_date'], 'api_source_billing_index');
        });

        Schema::create('api_failure_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_integration_id')->constrained()->cascadeOnDelete();
            $table->string('operation', 128);
            $table->string('failure_type', 32);
            $table->unsignedSmallInteger('provider_status')->nullable();
            $table->string('failure_code', 64);
            $table->boolean('is_retryable')->default(false);
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->char('correlation_id', 36)->nullable();
            $table->json('details_json')->nullable();
            $table->timestampTz('occurred_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_failure_logs');
        Schema::dropIfExists('api_consumption_logs');
        Schema::dropIfExists('api_health_checks');
        Schema::dropIfExists('api_credentials_metadata');
        Schema::dropIfExists('api_integrations');
        Schema::dropIfExists('checker_approvals');
        Schema::dropIfExists('manual_verification_corrections');
        Schema::dropIfExists('manual_verification_actions');
        Schema::dropIfExists('manual_verification_assignments');
        Schema::dropIfExists('manual_verification_cases');
        Schema::dropIfExists('vahan_lookup_logs');
        Schema::dropIfExists('vehicle_registry_cache');
        Schema::dropIfExists('gstin_lookup_usage');
        Schema::dropIfExists('gstin_lookup_logs');
        Schema::dropIfExists('gstin_registry_cache');
    }
};
