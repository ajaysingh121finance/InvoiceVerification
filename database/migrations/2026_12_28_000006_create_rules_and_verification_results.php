<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rule_parameters', function (Blueprint $table) {
            $table->id();
            $table->string('code', 128)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('platform_owned')->default(true);
            $table->string('data_type', 32);
            $table->boolean('hard_stop_default')->default(false);
            $table->string('reason_code_group', 64)->nullable();
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampsTz(6);
        });

        Schema::create('rule_check_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('implementation_key', 128);
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampsTz(6);
        });

        Schema::create('reason_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 128)->unique();
            $table->string('category', 32);
            $table->text('human_readable_template');
            $table->string('severity_default', 32)->default('REVIEW');
            $table->boolean('blocks_stp')->default(false);
            $table->boolean('is_overrideable')->default(false);
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampsTz(6);
        });

        Schema::create('rule_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('name');
            $table->string('scope_type', 32)->default('TENANT');
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('rule_set_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_set_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('status', 32)->default('DRAFT');
            $table->timestampTz('effective_at', 6);
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at', 6)->nullable();
            $table->char('immutable_payload_hash', 64);
            $table->json('configuration_snapshot_json')->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'rule_set_id', 'version_number'], 'rule_set_version_unique');
            $table->unique(['tenant_id', 'rule_set_id', 'effective_at'], 'rule_set_effective_unique');
            $table->index(['tenant_id', 'status', 'effective_at']);
        });

        Schema::create('rule_configurations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_set_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_parameter_id')->constrained()->restrictOnDelete();
            $table->foreignId('rule_check_type_id')->constrained()->restrictOnDelete();
            $table->boolean('enabled')->default(true);
            $table->string('severity', 32)->default('REVIEW');
            $table->json('threshold_json')->nullable();
            $table->decimal('tolerance', 19, 6)->default(0);
            $table->string('applicable_product', 64)->nullable();
            $table->string('applicable_invoice_type', 32)->nullable();
            $table->string('applicable_document', 32)->nullable();
            $table->string('fail_reason_code', 128)->nullable();
            $table->string('unable_reason_code', 128)->nullable();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'rule_set_version_id', 'rule_parameter_id'], 'rule_parameter_config_unique');
        });

        Schema::create('rule_applicabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_set_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_configuration_id')->constrained()->cascadeOnDelete();
            $table->string('applicable_product', 64)->nullable();
            $table->string('invoice_type', 32)->nullable();
            $table->string('document_role', 32)->nullable();
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('is_mandatory')->default(false);
            $table->json('condition_json')->nullable();
            $table->timestampsTz(6);
        });

        Schema::create('rule_approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_set_version_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('PENDING');
            $table->timestampTz('submitted_at', 6)->useCurrent();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->text('comments')->nullable();
            $table->char('proposed_payload_hash', 64);
            $table->timestampTz('created_at', 6)->useCurrent();
        });

        Schema::create('rule_test_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_set_version_id')->constrained()->cascadeOnDelete();
            $table->string('run_type', 32);
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('base_request_count')->default(0);
            $table->string('status', 32)->default('QUEUED');
            $table->timestampTz('started_at', 6)->nullable();
            $table->timestampTz('completed_at', 6)->nullable();
            $table->json('summary_json')->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
        });

        Schema::create('rule_test_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_test_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_request_id')->constrained()->cascadeOnDelete();
            $table->string('old_decision', 32)->nullable();
            $table->string('new_decision', 32)->nullable();
            $table->string('old_status', 64)->nullable();
            $table->string('new_status', 64)->nullable();
            $table->json('delta_json')->nullable();
            $table->string('result_status', 32)->default('PENDING');
            $table->timestampTz('created_at', 6)->useCurrent();
        });

        Schema::table('verification_requests', function (Blueprint $table) {
            $table->foreignId('rule_set_version_id')->nullable()->after('status')->constrained('rule_set_versions')->nullOnDelete();
        });

        Schema::create('verification_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->foreignId('rule_set_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('ledger_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 32);
            $table->string('overall_result', 32)->nullable();
            $table->timestampTz('started_at', 6)->useCurrent();
            $table->timestampTz('completed_at', 6)->nullable();
            $table->char('source_snapshot_hash', 64);
            $table->char('rule_snapshot_hash', 64);
            $table->char('correlation_id', 36)->nullable();
            $table->string('triggered_by', 128)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'verification_request_id', 'attempt_number'], 'request_verification_attempt_unique');
            $table->index(['tenant_id', 'status', 'started_at']);
        });

        Schema::create('verification_parameter_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_parameter_id')->constrained()->restrictOnDelete();
            $table->foreignId('rule_configuration_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('applicable')->default(true);
            $table->string('severity', 32)->nullable();
            $table->string('result_status', 32);
            $table->string('reason_code', 128)->nullable();
            $table->text('human_reason')->nullable();
            $table->string('source_reference', 255)->nullable();
            $table->timestampTz('executed_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'verification_run_id', 'rule_parameter_id'], 'run_parameter_result_unique');
        });

        Schema::create('verification_source_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('verification_parameter_result_id');
            $table->foreign('verification_parameter_result_id', 'verification_source_parameter_fk')
                ->references('id')
                ->on('verification_parameter_results')
                ->cascadeOnDelete();
            $table->string('source_kind', 32);
            $table->binary('source_value_encrypted')->nullable();
            $table->text('normalized_value')->nullable();
            $table->text('comparison_value')->nullable();
            $table->string('source_reference', 255)->nullable();
            $table->timestampTz('executed_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'verification_parameter_result_id'], 'source_value_parameter_index');
        });

        Schema::create('verification_decision_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_run_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('decision', 32);
            $table->json('reason_codes_json')->nullable();
            $table->boolean('hard_stop_triggered')->default(false);
            $table->boolean('manual_review_required')->default(false);
            $table->json('information_only_failures_json')->nullable();
            $table->char('evidence_snapshot_hash', 64);
            $table->timestampTz('logged_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_decision_logs');
        Schema::dropIfExists('verification_source_values');
        Schema::dropIfExists('verification_parameter_results');
        Schema::dropIfExists('verification_runs');
        Schema::table('verification_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('rule_set_version_id'));
        Schema::dropIfExists('rule_test_results');
        Schema::dropIfExists('rule_test_runs');
        Schema::dropIfExists('rule_approval_requests');
        Schema::dropIfExists('rule_applicabilities');
        Schema::dropIfExists('rule_configurations');
        Schema::dropIfExists('rule_set_versions');
        Schema::dropIfExists('rule_sets');
        Schema::dropIfExists('reason_codes');
        Schema::dropIfExists('rule_check_types');
        Schema::dropIfExists('rule_parameters');
    }
};
