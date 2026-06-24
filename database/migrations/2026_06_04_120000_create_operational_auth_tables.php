<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_consumer_credentials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('api_consumer_id');
            $table->string('credential_id', 160)->unique();
            $table->string('secret_hash', 255);
            $table->string('secret_hint', 40)->nullable();
            $table->string('status', 40)->default('active');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('rotated_at')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->string('created_by', 190)->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->text('revoked_reason')->nullable();
            $table->timestampsTz();

            $table->foreign('api_consumer_id')->references('id')->on('api_consumers')->cascadeOnDelete();
            $table->index('api_consumer_id');
            $table->index('status');
        });

        Schema::create('auth_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('token_hash', 64)->unique();
            $table->string('subject_type', 40);
            $table->uuid('subject_id')->nullable();
            $table->uuid('api_consumer_id')->nullable();
            $table->uuid('calendar_account_id')->nullable();
            $table->string('source_system', 100)->nullable();
            $table->string('auth_mode', 40);
            $table->json('permissions')->nullable();
            $table->json('scopes')->nullable();
            $table->json('actor_metadata')->nullable();
            $table->timestampTz('issued_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('refresh_expires_at')->nullable();
            $table->uuid('session_chain_id');
            $table->uuid('parent_session_id')->nullable();
            $table->timestampTz('absolute_expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->text('revoked_reason')->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestampsTz();

            $table->foreign('api_consumer_id')->references('id')->on('api_consumers')->nullOnDelete();
            $table->foreign('calendar_account_id')->references('id')->on('calendar_accounts')->nullOnDelete();
            $table->index('api_consumer_id');
            $table->index('calendar_account_id');
            $table->index('expires_at');
            $table->index('absolute_expires_at');
            $table->index('session_chain_id');
            $table->index('revoked_at');
            $table->index('source_system');
        });

        Schema::table('auth_sessions', function (Blueprint $table): void {
            $table->foreign('parent_session_id')->references('id')->on('auth_sessions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_sessions');
        Schema::dropIfExists('api_consumer_credentials');
    }
};
