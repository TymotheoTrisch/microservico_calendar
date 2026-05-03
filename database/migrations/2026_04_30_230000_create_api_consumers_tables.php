<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_consumers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('consumer_id', 100)->unique();
            $table->string('display_name', 190);
            $table->string('entra_app_id', 190)->unique();
            $table->string('source_system', 100);
            $table->boolean('enabled')->default(true);
            $table->boolean('allow_all_accounts')->default(false);
            $table->text('description')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->timestamps();

            $table->index('source_system');
            $table->index('enabled');
        });

        Schema::create('api_consumer_scopes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('consumer_id');
            $table->string('scope', 120);
            $table->timestamp('created_at')->nullable();

            $table->foreign('consumer_id')->references('id')->on('api_consumers')->cascadeOnDelete();
            $table->unique(['consumer_id', 'scope']);
        });

        Schema::create('api_consumer_operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('consumer_id');
            $table->string('operation', 120);
            $table->timestamp('created_at')->nullable();

            $table->foreign('consumer_id')->references('id')->on('api_consumers')->cascadeOnDelete();
            $table->unique(['consumer_id', 'operation']);
        });

        Schema::create('api_consumer_grants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('consumer_id');
            $table->string('grant_type', 40);
            $table->string('grant_value', 190);
            $table->timestamp('created_at')->nullable();

            $table->foreign('consumer_id')->references('id')->on('api_consumers')->cascadeOnDelete();
            $table->unique(['consumer_id', 'grant_type', 'grant_value']);
            $table->index(['grant_type', 'grant_value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_consumer_grants');
        Schema::dropIfExists('api_consumer_operations');
        Schema::dropIfExists('api_consumer_scopes');
        Schema::dropIfExists('api_consumers');
    }
};
