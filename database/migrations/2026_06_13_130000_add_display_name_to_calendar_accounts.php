<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_accounts', function (Blueprint $table): void {
            if (! Schema::hasColumn('calendar_accounts', 'display_name')) {
                $table->string('display_name', 190)->nullable()->after('owner_email');
            }
        });
    }

    public function down(): void
    {
        Schema::table('calendar_accounts', function (Blueprint $table): void {
            if (Schema::hasColumn('calendar_accounts', 'display_name')) {
                $table->dropColumn('display_name');
            }
        });
    }
};
