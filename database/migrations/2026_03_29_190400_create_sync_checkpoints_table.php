<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_checkpoints', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('calendar_account_id')->nullable()->constrained('calendar_accounts')->nullOnDelete();
            $table->string('provider', 100);
            $table->string('checkpoint_key', 190);
            $table->text('checkpoint_token')->nullable();
            $table->timestampTz('synced_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestampsTz();

            $table->unique(['provider', 'checkpoint_key'], 'sync_checkpoints_provider_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_checkpoints');
    }
};
