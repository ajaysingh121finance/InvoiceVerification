<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('public_id', 36)->unique();
            $table->string('document_type', 32);
            $table->binary('original_filename_encrypted')->nullable();
            $table->string('s3_bucket', 255);
            $table->string('s3_key', 1024);
            $table->string('mime_type', 128);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256_checksum', 64);
            $table->string('malware_status', 32)->default('PENDING');
            $table->timestampTz('malware_scanned_at', 6)->nullable();
            $table->string('malware_engine', 128)->nullable();
            $table->string('status', 32)->default('RECEIVED');
            $table->unsignedInteger('version_count')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'public_id']);
            $table->unique(['tenant_id', 's3_bucket', 's3_key']);
            $table->index(['tenant_id', 'document_type', 'status', 'created_at']);
        });

        Schema::create('verification_request_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->string('document_role', 32);
            $table->boolean('is_mandatory')->default(false);
            $table->timestampTz('received_at', 6)->useCurrent();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'verification_request_id', 'document_role'], 'request_document_role_unique');
            $table->index(['tenant_id', 'document_id']);
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('purpose', 32);
            $table->string('s3_bucket', 255);
            $table->string('s3_key', 1024);
            $table->char('sha256_checksum', 64);
            $table->string('mime_type', 128);
            $table->unsignedBigInteger('size_bytes');
            $table->string('kms_key_arn', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'document_id', 'version_number', 'purpose'], 'document_version_purpose_unique');
        });

        Schema::create('ocr_providers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->string('status', 32)->default('ACTIVE');
            $table->json('supported_document_types_json')->nullable();
            $table->unsignedInteger('default_timeout_ms')->default(30000);
            $table->unsignedSmallInteger('default_max_attempts')->default(3);
            $table->string('secret_reference', 255)->nullable();
            $table->json('configuration_json')->nullable();
            $table->timestampsTz(6);
        });

        Schema::create('document_ocr_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ocr_provider_id')->constrained()->restrictOnDelete();
            $table->string('job_type', 32);
            $table->string('external_job_id', 191)->nullable();
            $table->string('status', 32)->default('QUEUED');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->timestampTz('queued_at', 6)->nullable();
            $table->timestampTz('started_at', 6)->nullable();
            $table->timestampTz('completed_at', 6)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'document_id', 'job_type'], 'document_ocr_job_unique');
            $table->index(['tenant_id', 'status', 'queued_at']);
        });

        Schema::create('ocr_extraction_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_ocr_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ocr_provider_id')->constrained()->restrictOnDelete();
            $table->string('provider_result_id', 191)->nullable();
            $table->string('status', 32);
            $table->decimal('confidence_score', 5, 4)->nullable();
            $table->json('raw_response_json')->nullable();
            $table->json('normalized_payload_json')->nullable();
            $table->char('checksum', 64)->nullable();
            $table->timestampTz('executed_at', 6)->useCurrent();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'document_id', 'document_ocr_job_id'], 'document_ocr_result_unique');
        });

        Schema::create('ocr_extracted_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ocr_extraction_result_id')->constrained()->cascadeOnDelete();
            $table->string('field_name', 128);
            $table->binary('raw_value_encrypted')->nullable();
            $table->text('normalized_value')->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->unsignedSmallInteger('page_number')->nullable();
            $table->json('bbox_json')->nullable();
            $table->string('source_type', 32)->default('OCR');
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'ocr_extraction_result_id', 'field_name'], 'ocr_extracted_field_unique');
        });

        Schema::create('document_processing_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('step', 64);
            $table->string('status', 32);
            $table->json('details_json')->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->timestampTz('started_at', 6)->nullable();
            $table->timestampTz('completed_at', 6)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'document_id', 'created_at']);
        });

        Schema::create('ocr_api_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ocr_provider_id')->constrained()->restrictOnDelete();
            $table->foreignId('document_ocr_job_id')->constrained()->cascadeOnDelete();
            $table->char('request_hash', 64)->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->string('provider_request_id', 191)->nullable();
            $table->decimal('cost_units', 19, 4)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'ocr_provider_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ocr_api_logs');
        Schema::dropIfExists('document_processing_logs');
        Schema::dropIfExists('ocr_extracted_fields');
        Schema::dropIfExists('ocr_extraction_results');
        Schema::dropIfExists('document_ocr_jobs');
        Schema::dropIfExists('ocr_providers');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('verification_request_documents');
        Schema::dropIfExists('documents');
    }
};
