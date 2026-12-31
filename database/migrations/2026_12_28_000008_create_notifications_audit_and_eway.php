<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ewaybill_ocr_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ocr_extraction_result_id')->nullable()->constrained()->nullOnDelete();
            $table->char('eway_bill_number_hash', 64)->nullable();
            $table->binary('eway_bill_number_encrypted')->nullable();
            $table->char('vehicle_number_hash', 64)->nullable();
            $table->string('status', 32);
            $table->json('raw_payload_json')->nullable();
            $table->json('normalized_payload_json')->nullable();
            $table->timestampTz('executed_at', 6)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'document_id']);
        });

        Schema::create('ewaybill_api_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_request_id')->nullable()->constrained()->nullOnDelete();
            $table->char('eway_bill_number_hash', 64);
            $table->string('provider', 64);
            $table->string('source', 16);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestampTz('fetched_at', 6)->nullable();
            $table->timestampTz('executed_at', 6)->useCurrent();
            $table->char('correlation_id', 36)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
        });

        Schema::create('webhook_configurations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('integration_id')->nullable()->constrained('tenant_integrations')->nullOnDelete();
            $table->binary('endpoint_url_encrypted')->nullable();
            $table->string('secret_arn', 255);
            $table->string('signing_algorithm', 32)->default('HMAC-SHA256');
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('timeout_ms')->default(10000);
            $table->unsignedSmallInteger('max_attempts')->default(5);
            $table->json('retry_schedule_json')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'integration_id']);
        });

        Schema::create('webhook_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_webhook_delivery_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_number');
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->char('response_hash', 64)->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestampTz('delivered_at', 6)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->text('failure_message')->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'verification_webhook_delivery_id', 'attempt_number'], 'webhook_attempt_unique');
        });

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 128);
            $table->string('channel', 32);
            $table->string('subject_template')->nullable();
            $table->text('body_template');
            $table->char('locale', 8)->default('en');
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'code', 'channel', 'locale'], 'tenant_notification_template_unique');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('recipient_email_hash', 64)->nullable();
            $table->string('channel', 32);
            $table->foreignId('template_id')->nullable()->constrained('notification_templates')->nullOnDelete();
            $table->binary('subject_encrypted')->nullable();
            $table->binary('body_encrypted')->nullable();
            $table->char('payload_hash', 64)->nullable();
            $table->string('status', 32)->default('QUEUED');
            $table->char('correlation_id', 36)->nullable();
            $table->timestampTz('sent_at', 6)->nullable();
            $table->timestampTz('read_at', 6)->nullable();
            $table->timestampsTz(6);
            $table->index(['tenant_id', 'recipient_user_id', 'status', 'created_at'], 'notification_queue_index');
        });

        Schema::create('notification_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notification_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 64);
            $table->string('provider_message_id', 191)->nullable();
            $table->string('status', 32);
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->string('failure_code', 64)->nullable();
            $table->timestampTz('delivered_at', 6)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'notification_id', 'attempt_number'], 'notification_attempt_unique');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('actor_type', 32);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 128);
            $table->string('entity_type', 128);
            $table->char('entity_id', 36)->nullable();
            $table->json('old_values_json')->nullable();
            $table->json('new_values_json')->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->char('user_agent_hash', 64)->nullable();
            $table->timestampTz('occurred_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'occurred_at']);
            $table->index(['tenant_id', 'entity_type', 'entity_id', 'occurred_at'], 'audit_entity_history_index');
        });

        Schema::create('user_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('activity_type', 64);
            $table->string('route', 255)->nullable();
            $table->string('entity_type', 128)->nullable();
            $table->char('entity_id', 36)->nullable();
            $table->string('result', 32);
            $table->char('correlation_id', 36)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->char('user_agent_hash', 64)->nullable();
            $table->timestampTz('occurred_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'user_id', 'occurred_at']);
        });

        Schema::create('authentication_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('actor_identity_hash', 64);
            $table->string('event_type', 64);
            $table->boolean('success');
            $table->string('failure_reason', 64)->nullable();
            $table->string('mfa_method', 32)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->char('user_agent_hash', 64)->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->timestampTz('occurred_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'actor_identity_hash', 'occurred_at'], 'auth_identity_history_index');
        });

        Schema::create('document_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_type', 32);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 64);
            $table->timestampTz('signed_url_issued_at', 6)->nullable();
            $table->timestampTz('signed_url_expires_at', 6)->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->timestampTz('occurred_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'document_id', 'occurred_at'], 'document_access_history_index');
        });

        Schema::create('security_event_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('event_type', 64);
            $table->string('severity', 32);
            $table->char('actor_identity_hash', 64)->nullable();
            $table->string('tenant_context', 64)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->json('details_json')->nullable();
            $table->timestampTz('occurred_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'event_type', 'occurred_at']);
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 128);
            $table->json('value_json')->nullable();
            $table->string('value_type', 32)->default('JSON');
            $table->binary('encrypted_value')->nullable();
            $table->timestampTz('effective_at', 6)->useCurrent();
            $table->string('status', 32)->default('ACTIVE');
            $table->foreignId('created_by')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestampsTz(6);
            $table->unique(['key', 'effective_at']);
        });

        Schema::create('email_configurations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('from_name');
            $table->string('from_address');
            $table->string('secret_arn', 255)->nullable();
            $table->json('configuration_json')->nullable();
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'provider']);
        });

        Schema::create('integration_provider_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('provider_type', 32);
            $table->string('provider_code', 64);
            $table->json('settings_json')->nullable();
            $table->binary('encrypted_settings')->nullable();
            $table->string('secret_arn', 255)->nullable();
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampTz('effective_at', 6)->useCurrent();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'provider_type', 'provider_code', 'effective_at'], 'tenant_provider_setting_unique');
        });

        Schema::create('system_configurations', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 32);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('key', 128);
            $table->json('value_json')->nullable();
            $table->binary('encrypted_value')->nullable();
            $table->timestampTz('effective_at', 6)->useCurrent();
            $table->string('status', 32)->default('ACTIVE');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz(6);
            $table->unique(['scope', 'tenant_id', 'key', 'effective_at'], 'system_config_effective_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_configurations');
        Schema::dropIfExists('integration_provider_settings');
        Schema::dropIfExists('email_configurations');
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('security_event_logs');
        Schema::dropIfExists('document_access_logs');
        Schema::dropIfExists('authentication_logs');
        Schema::dropIfExists('user_activity_logs');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notification_delivery_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('webhook_delivery_logs');
        Schema::dropIfExists('webhook_configurations');
        Schema::dropIfExists('ewaybill_api_logs');
        Schema::dropIfExists('ewaybill_ocr_results');
    }
};
