<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('entra_object_id', 191)->nullable()->unique();
            $table->string('entra_tenant_id', 191)->nullable();
            $table->string('email', 191)->unique();
            $table->string('name', 191);
            $table->string('status', 40)->default('active');
            $table->timestampTz('last_login_at')->nullable();
            $table->timestampTz('disabled_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'email']);
        });

        Schema::create('admin_roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120)->unique();
            $table->string('display_name', 191);
            $table->text('description')->nullable();
            $table->timestampsTz();
        });

        Schema::create('admin_role_permissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('role_id');
            $table->string('permission', 160);
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('role_id')->references('id')->on('admin_roles')->cascadeOnDelete();
            $table->unique(['role_id', 'permission']);
        });

        Schema::create('admin_user_roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('role_id');
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('user_id')->references('id')->on('admin_users')->cascadeOnDelete();
            $table->foreign('role_id')->references('id')->on('admin_roles')->cascadeOnDelete();
            $table->unique(['user_id', 'role_id']);
        });

        Schema::create('admin_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('token_hash', 64)->unique();
            $table->timestampTz('issued_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestampsTz();

            $table->foreign('user_id')->references('id')->on('admin_users')->cascadeOnDelete();
            $table->index(['user_id', 'expires_at', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_sessions');
        Schema::dropIfExists('admin_user_roles');
        Schema::dropIfExists('admin_role_permissions');
        Schema::dropIfExists('admin_roles');
        Schema::dropIfExists('admin_users');
    }
};
