<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledgers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('public_id', 36)->unique();
            $table->foreignId('seller_customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('buyer_customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('relationship_id')->constrained('customer_buyer_relationships')->restrictOnDelete();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->binary('ledger_number_encrypted')->nullable();
            $table->char('ledger_number_hash', 64)->nullable();
            $table->date('ledger_date')->nullable();
            $table->decimal('closing_balance', 19, 4)->nullable();
            $table->decimal('available_balance', 19, 4)->nullable();
            $table->date('last_entry_date')->nullable();
            $table->char('currency', 3)->default('INR');
            $table->string('ocr_status', 32)->default('PENDING');
            $table->unsignedBigInteger('receipt_sequence')->nullable();
            $table->timestampTz('received_at', 6)->useCurrent();
            $table->timestampTz('latest_for_relationship_at', 6)->nullable();
            $table->timestampTz('superseded_at', 6)->nullable();
            $table->char('source_checksum', 64);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz(6);
            $table->index(['tenant_id', 'relationship_id', 'received_at'], 'ledger_relationship_received_index');
            $table->index(['tenant_id', 'relationship_id', 'latest_for_relationship_at'], 'ledger_latest_relationship_index');
        });

        Schema::create('ledger_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ledger_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->date('entry_date')->nullable();
            $table->binary('invoice_number_encrypted')->nullable();
            $table->char('invoice_number_hash', 64)->nullable();
            $table->decimal('invoice_amount', 19, 4)->nullable();
            $table->decimal('paid_amount', 19, 4)->nullable();
            $table->decimal('outstanding_amount', 19, 4)->nullable();
            $table->string('transaction_type', 32)->nullable();
            $table->binary('description_encrypted')->nullable();
            $table->decimal('ocr_field_confidence', 5, 4)->nullable();
            $table->unsignedSmallInteger('source_page')->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'ledger_id', 'row_number']);
            $table->index(['tenant_id', 'ledger_id', 'entry_date'], 'ledger_row_entry_date_index');
            $table->index(['tenant_id', 'invoice_number_hash'], 'ledger_invoice_number_index');
        });

        Schema::create('ledger_ocr_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ledger_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->foreignId('ocr_extraction_result_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 32);
            $table->decimal('closing_balance', 19, 4)->nullable();
            $table->date('last_entry_date')->nullable();
            $table->json('raw_payload_json')->nullable();
            $table->json('normalized_payload_json')->nullable();
            $table->timestampTz('executed_at', 6)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
        });

        Schema::create('ledger_processing_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ledger_id')->constrained()->cascadeOnDelete();
            $table->string('step', 64);
            $table->string('status', 32);
            $table->unsignedSmallInteger('attempt_count')->default(1);
            $table->json('details_json')->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->timestampTz('started_at', 6)->nullable();
            $table->timestampTz('completed_at', 6)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['tenant_id', 'ledger_id', 'created_at']);
        });

        Schema::create('ledger_balance_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ledger_id')->constrained()->restrictOnDelete();
            $table->foreignId('relationship_id')->constrained('customer_buyer_relationships')->restrictOnDelete();
            $table->foreignId('verification_request_id')->constrained()->cascadeOnDelete();
            $table->decimal('reserved_amount', 19, 4);
            $table->char('currency', 3)->default('INR');
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampTz('reserved_at', 6)->useCurrent();
            $table->timestampTz('released_at', 6)->nullable();
            $table->text('release_reason')->nullable();
            $table->unsignedBigInteger('reservation_version')->default(1);
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'ledger_id', 'verification_request_id'], 'ledger_request_reservation_unique');
            $table->unique(['tenant_id', 'relationship_id', 'verification_request_id'], 'relationship_request_reservation_unique');
            $table->index(['tenant_id', 'ledger_id', 'status'], 'ledger_reservation_status_index');
            $table->index(['tenant_id', 'relationship_id', 'status'], 'relationship_reservation_index');
        });

        Schema::create('ledger_invoice_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ledger_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ledger_row_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verification_request_id')->constrained()->cascadeOnDelete();
            $table->char('invoice_number_hash', 64);
            $table->decimal('invoice_amount', 19, 4)->nullable();
            $table->decimal('paid_amount', 19, 4)->nullable();
            $table->string('match_status', 32);
            $table->timestampTz('matched_at', 6)->useCurrent();
            $table->unsignedBigInteger('rule_set_version_id')->nullable();
            $table->json('match_evidence_json')->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->unique(['tenant_id', 'verification_request_id', 'ledger_id', 'ledger_row_id'], 'ledger_request_row_match_unique');
            $table->index(['tenant_id', 'ledger_id', 'invoice_number_hash'], 'ledger_invoice_match_index');
        });

        Schema::table('verification_requests', function (Blueprint $table) {
            $table->foreignId('ledger_id')->nullable()->after('status')->constrained('ledgers')->nullOnDelete();
            $table->timestampTz('selected_ledger_at', 6)->nullable()->after('ledger_id');
        });
    }

    public function down(): void
    {
        Schema::table('verification_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ledger_id');
            $table->dropColumn('selected_ledger_at');
        });
        Schema::dropIfExists('ledger_invoice_matches');
        Schema::dropIfExists('ledger_balance_reservations');
        Schema::dropIfExists('ledger_processing_logs');
        Schema::dropIfExists('ledger_ocr_results');
        Schema::dropIfExists('ledger_rows');
        Schema::dropIfExists('ledgers');
    }
};
