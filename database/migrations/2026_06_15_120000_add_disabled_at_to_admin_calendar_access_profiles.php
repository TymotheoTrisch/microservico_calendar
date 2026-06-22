<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_calendar_access_profiles', function (Blueprint $table): void {
            $table->timestampTz('disabled_at')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('admin_calendar_access_profiles', function (Blueprint $table): void {
            $table->dropColumn('disabled_at');
        });
    }
};
