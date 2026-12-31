<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('public_id', 36)->unique();
            $table->foreignId('integration_id')->constrained('tenant_integrations')->restrictOnDelete();
            $table->string('lms_request_id', 191);
            $table->foreignId('seller_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('buyer_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('relationship_id')->nullable()->constrained('customer_buyer_relationships')->nullOnDelete();
            $table->binary('invoice_number_encrypted')->nullable();
            $table->char('invoice_number_hash', 64)->nullable();
            $table->date('invoice_date')->nullable();
            $table->decimal('invoice_amount', 19, 4)->nullable();
            $table->char('currency', 3)->default('INR');
            $table->string('invoice_type', 32)->nullable();
            $table->string('product_type', 64)->nullable();
            $table->string('status', 64)->default('RECEIVED');
            $table->char('correlation_id', 36)->nullable();
            $table->timestampTz('received_at', 6)->useCurrent();
            $table->timestampTz('acknowledged_at', 6)->nullable();
            $table->timestampTz('processed_at', 6)->nullable();
            $table->timestampTz('finalized_at', 6)->nullable();
            $table->timestampTz('withdrawn_at', 6)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->text('failure_message')->nullable();
            $table->timestampsTz(6);

            $table->unique(['tenant_id', 'integration_id', 'lms_request_id'], 'tenant_lms_request_unique');
            $table->index(['tenant_id', 'status', 'received_at']);
            $table->index(['tenant_id', 'relationship_id', 'received_at'], 'request_relationship_received_index');
            $table->index(['tenant_id', 'invoice_number_hash'], 'request_tenant_invoice_hash_index');
        });

        Schema::create('verification_request_payloads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('payload_version')->default(1);
            $table->char('canonical_payload_hash', 64);
            $table->json('payload_json')->nullable();
            $table->binary('payload_encrypted')->nullable();
            $table->timestampTz('received_at', 6)->useCurrent();
            $table->char('source_ip_hash', 64)->nullable();
            $table->timestampsTz(6);
            $table->unique(['verification_request_id', 'payload_version'], 'request_payload_version_unique');
        });

        Schema::create('verification_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_request_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 64)->nullable();
            $table->string('to_status', 64);
            $table->text('transition_reason')->nullable();
            $table->foreignId('acted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('acted_by_service', 128)->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestampTz('transitioned_at', 6)->useCurrent();
            $table->timestampsTz(6);
            $table->index(['tenant_id', 'verification_request_id', 'transitioned_at'], 'request_status_history_index');
        });

        Schema::create('verification_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('integration_id')->constrained('tenant_integrations')->cascadeOnDelete();
            $table->char('idempotency_key_hash', 64);
            $table->char('canonical_payload_hash', 64);
            $table->foreignId('verification_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('response_status')->default(202);
            $table->char('response_body_hash', 64)->nullable();
            $table->timestampTz('received_at', 6)->useCurrent();
            $table->timestampTz('expires_at', 6);
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'integration_id', 'idempotency_key_hash'], 'tenant_idempotency_key_unique');
            $table->index(['tenant_id', 'expires_at'], 'tenant_idempotency_expiry_index');
        });

        Schema::create('verification_webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_request_id')->constrained()->cascadeOnDelete();
            $table->char('event_id', 36)->unique();
            $table->char('payload_hash', 64);
            $table->json('payload_json')->nullable();
            $table->string('signature_version', 32)->nullable();
            $table->string('status', 32)->default('QUEUED');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->timestampTz('next_attempt_at', 6)->nullable();
            $table->timestampTz('delivered_at', 6)->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->text('last_error_message')->nullable();
            $table->timestampsTz(6);
            $table->index(['tenant_id', 'status', 'next_attempt_at'], 'tenant_webhook_retry_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_webhook_deliveries');
        Schema::dropIfExists('verification_idempotency_keys');
        Schema::dropIfExists('verification_status_histories');
        Schema::dropIfExists('verification_request_payloads');
        Schema::dropIfExists('verification_requests');
    }
};
