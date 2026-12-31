<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 36)->unique();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->string('status', 32)->default('PENDING');
            $table->timestampTz('onboarded_at', 6)->nullable();
            $table->timestampsTz(6);
            $table->index(['status', 'created_at']);
        });

        Schema::create('tenant_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('legal_name');
            $table->binary('registration_number_encrypted')->nullable();
            $table->binary('gstin_encrypted')->nullable();
            $table->json('address_json')->nullable();
            $table->timestampsTz(6);
        });

        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('setting_key', 128);
            $table->string('value_type', 32);
            $table->json('setting_value_json')->nullable();
            $table->binary('encrypted_value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'setting_key']);
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_system_role')->default(false);
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 128);
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->timestampsTz(6);
            $table->unique(['tenant_id', 'role_id', 'permission_id']);
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assigned_at', 6)->useCurrent();
            $table->timestampTz('revoked_at', 6)->nullable();
            $table->timestampsTz(6);
            $table->index(['tenant_id', 'user_id', 'revoked_at']);
            $table->index(['tenant_id', 'role_id', 'revoked_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenants')->nullOnDelete();
        });

        Schema::create('platform_users', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 36)->unique();
            $table->binary('email_encrypted');
            $table->char('email_hash', 64)->unique();
            $table->string('password');
            $table->string('status', 32)->default('ACTIVE');
            $table->timestampTz('last_login_at', 6)->nullable();
            $table->timestampsTz(6);
        });

        Schema::create('platform_roles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestampsTz(6);
        });

        Schema::create('platform_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 128)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestampsTz(6);
        });

        Schema::create('platform_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_permission_id')->constrained()->cascadeOnDelete();
            $table->timestampsTz(6);
            $table->unique(['platform_role_id', 'platform_permission_id'], 'platform_role_permission_unique');
        });

        Schema::create('platform_user_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestampTz('assigned_at', 6)->useCurrent();
            $table->timestampTz('revoked_at', 6)->nullable();
            $table->timestampsTz(6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_user_roles');
        Schema::dropIfExists('platform_role_permissions');
        Schema::dropIfExists('platform_permissions');
        Schema::dropIfExists('platform_roles');
        Schema::dropIfExists('platform_users');
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['tenant_id']));
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('tenant_settings');
        Schema::dropIfExists('tenant_profiles');
        Schema::dropIfExists('tenants');
    }
};
