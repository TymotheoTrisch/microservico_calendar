<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_directory_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('owner_email', 190);
            $table->string('team_code', 80)->nullable();
            $table->string('team_name', 150)->nullable();
            $table->string('sector_code', 80)->nullable();
            $table->string('sector_name', 150)->nullable();
            $table->string('leader_email', 190)->nullable();
            $table->json('external_identifiers')->nullable();
            $table->string('provider_source', 80)->default('database_provider');
            $table->timestampsTz();

            $table->unique('owner_email', 'organization_directory_entries_owner_email_unique');
            $table->index(['team_code', 'sector_code'], 'organization_directory_entries_team_sector_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_directory_entries');
    }
};
