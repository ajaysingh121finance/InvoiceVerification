<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ewaybill_registry_cache', function (Blueprint $table) {
            $table->id();
            $table->char('eway_bill_number_hash', 64)->unique();
            $table->binary('eway_bill_number_encrypted')->nullable();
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
            $table->index(['status', 'expires_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ewaybill_registry_cache');
    }
};
