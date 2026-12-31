<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('plan_code', 64);
            $table->string('billing_model', 32);
            $table->string('status', 32)->default('ACTIVE');
            $table->unsignedInteger('monthly_request_limit')->nullable();
            $table->timestampTz('starts_at', 6);
            $table->timestampTz('ends_at', 6)->nullable();
            $table->json('metadata')->nullable();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'plan_code', 'starts_at'], 'tenant_subscription_unique');
        });

        Schema::create('customer_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 128);
            $table->json('old_values_json')->nullable();
            $table->json('new_values_json')->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'customer_id', 'created_at'], 'customer_activity_history');
        });

        Schema::create('ocr_correction_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ocr_extraction_result_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ocr_extracted_field_id')->constrained()->cascadeOnDelete();
            $table->binary('old_value_encrypted')->nullable();
            $table->binary('new_value_encrypted')->nullable();
            $table->text('normalised_old_value')->nullable();
            $table->text('normalised_new_value')->nullable();
            $table->text('correction_reason');
            $table->foreignId('made_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('checked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approval_status', 32)->default('PENDING');
            $table->timestampTz('corrected_at', 6)->useCurrent();
            $table->timestampsTz(6);
        });

        Schema::create('manual_verification_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('manual_verification_cases')->cascadeOnDelete();
            $table->unsignedBigInteger('verification_parameter_result_id');
            $table->foreign('verification_parameter_result_id', 'manual_override_parameter_fk')
                ->references('id')
                ->on('verification_parameter_results')
                ->restrictOnDelete();
            $table->foreignId('override_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('checker_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('override_reason');
            $table->string('previous_result', 32);
            $table->string('overridden_result', 32);
            $table->boolean('hard_stop')->default(false);
            $table->string('approval_status', 32)->default('PENDING');
            $table->timestampTz('approved_at', 6)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'case_id', 'verification_parameter_result_id'], 'case_parameter_override_unique');
            $table->index(['tenant_id', 'case_id'], 'case_override_index');
        });

        Schema::create('manual_verification_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('manual_verification_cases')->cascadeOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->restrictOnDelete();
            $table->binary('comment_encrypted');
            $table->string('comment_type', 32)->default('GENERAL');
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'case_id', 'created_at'], 'manual_comment_history');
        });

        Schema::create('user_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('session_token_hash', 64)->unique();
            $table->char('ip_hash', 64)->nullable();
            $table->char('user_agent_hash', 64)->nullable();
            $table->timestampTz('last_activity_at', 6)->nullable();
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('revoked_at', 6)->nullable();
            $table->timestampsTz(6);
            $table->index(['tenant_id', 'user_id', 'expires_at'], 'user_session_expiry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_sessions');
        Schema::dropIfExists('manual_verification_comments');
        Schema::dropIfExists('manual_verification_overrides');
        Schema::dropIfExists('ocr_correction_histories');
        Schema::dropIfExists('customer_activity_logs');
        Schema::dropIfExists('tenant_subscriptions');
    }
};
