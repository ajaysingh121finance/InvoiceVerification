<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('integration_type', 32);
            $table->string('provider_code', 64);
            $table->string('name');
            $table->string('status', 32)->default('ACTIVE');
            $table->string('environment', 32)->default('production');
            $table->unsignedSmallInteger('priority')->default(100);
            $table->json('configuration_json')->nullable();
            $table->string('secret_reference', 255)->nullable();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'integration_type', 'provider_code', 'environment'], 'tenant_integration_unique');
            $table->index(['tenant_id', 'integration_type', 'status']);
        });

        Schema::create('tenant_api_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_integration_id')->constrained()->cascadeOnDelete();
            $table->string('credential_type', 32);
            $table->string('name');
            $table->char('public_key_fingerprint', 64)->nullable();
            $table->string('secret_arn', 255)->nullable();
            $table->string('secret_version', 128)->nullable();
            $table->timestampTz('issued_at', 6)->nullable();
            $table->timestampTz('expires_at', 6)->nullable();
            $table->timestampTz('rotated_at', 6)->nullable();
            $table->timestampTz('revoked_at', 6)->nullable();
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'public_key_fingerprint'], 'tenant_api_key_fingerprint_unique');
            $table->index(['tenant_id', 'status', 'expires_at']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('public_id', 36)->unique();
            $table->string('party_type', 16);
            $table->string('display_name');
            $table->string('normalized_name');
            $table->char('name_hash', 64)->nullable();
            $table->binary('pan_encrypted')->nullable();
            $table->string('status', 32)->default('ACTIVE');
            $table->string('source', 32)->default('MANUAL');
            $table->json('metadata_json')->nullable();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'public_id']);
            $table->index(['tenant_id', 'party_type', 'normalized_name']);
        });

        Schema::create('customer_gstins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->char('gstin_hash', 64);
            $table->binary('gstin_encrypted')->nullable();
            $table->string('status', 32)->default('UNKNOWN');
            $table->timestampTz('verified_at', 6)->nullable();
            $table->string('source', 32)->default('MANUAL');
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'gstin_hash']);
            $table->index(['tenant_id', 'customer_id']);
        });

        Schema::create('customer_buyer_relationships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seller_customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('buyer_customer_id')->constrained('customers')->cascadeOnDelete();
            $table->char('relationship_key_hash', 64);
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampTz('first_request_at', 6)->nullable();
            $table->timestampTz('checker_required_until', 6)->nullable();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'seller_customer_id', 'buyer_customer_id'], 'customer_relationship_unique');
            $table->unique(['tenant_id', 'relationship_key_hash'], 'customer_relationship_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_buyer_relationships');
        Schema::dropIfExists('customer_gstins');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('tenant_api_credentials');
        Schema::dropIfExists('tenant_integrations');
    }
};
