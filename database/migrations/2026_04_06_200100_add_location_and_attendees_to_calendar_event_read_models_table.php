<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_event_read_models', function (Blueprint $table): void {
            $table->json('location')->nullable()->after('metadata');
            $table->json('attendees')->nullable()->after('location');
        });
    }

    public function down(): void
    {
        Schema::table('calendar_event_read_models', function (Blueprint $table): void {
            $table->dropColumn(['location', 'attendees']);
        });
    }
};
