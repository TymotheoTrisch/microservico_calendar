<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admin_user_calendar_access')) {
            return;
        }

        Schema::create('admin_user_calendar_access', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('profile_id');
            $table->timestamps();

            $table->unique('user_id', 'admin_user_calendar_access_user_unique');
            $table->foreign('user_id', 'admin_user_calendar_access_user_fk')
                ->references('id')
                ->on('admin_users')
                ->cascadeOnDelete();
            $table->foreign('profile_id', 'admin_user_calendar_access_profile_fk')
                ->references('id')
                ->on('admin_calendar_access_profiles')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_user_calendar_access');
    }
};
