<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_jobs', function (Blueprint $table): void {
            $table->foreignUuid('calendar_account_id')->nullable()->after('provider')->constrained('calendar_accounts')->nullOnDelete();
            $table->index(['job_type', 'calendar_account_id', 'status'], 'sync_jobs_type_account_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('sync_jobs', function (Blueprint $table): void {
            $table->dropForeign(['calendar_account_id']);
            $table->dropIndex('sync_jobs_type_account_status_index');
            $table->dropColumn('calendar_account_id');
        });
    }
};
