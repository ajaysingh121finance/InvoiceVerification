<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verification_requests', function (Blueprint $table) {
            $table->binary('seller_pan_encrypted')->nullable()->after('buyer_customer_id');
            $table->binary('buyer_pan_encrypted')->nullable()->after('seller_pan_encrypted');
            $table->char('seller_pan_hash', 64)->nullable()->after('buyer_pan_encrypted');
            $table->char('buyer_pan_hash', 64)->nullable()->after('seller_pan_hash');
            $table->char('seller_gstin_hash', 64)->nullable()->after('buyer_pan_hash');
            $table->char('buyer_gstin_hash', 64)->nullable()->after('seller_gstin_hash');
            $table->decimal('receivable_amount', 19, 4)->nullable()->after('invoice_amount');
            $table->json('e_invoice_payload_json')->nullable()->after('product_type');
        });
    }

    public function down(): void
    {
        Schema::table('verification_requests', function (Blueprint $table) {
            $table->dropColumn([
                'seller_pan_encrypted', 'buyer_pan_encrypted', 'seller_pan_hash', 'buyer_pan_hash',
                'seller_gstin_hash', 'buyer_gstin_hash', 'receivable_amount', 'e_invoice_payload_json',
            ]);
        });
    }
};
