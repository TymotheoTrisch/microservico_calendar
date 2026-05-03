<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_event_read_models', function (Blueprint $table): void {
            $table->string('description_format', 20)->default('text')->after('description');
            $table->boolean('response_requested')->default(true)->after('attendees');
            $table->boolean('allow_new_time_proposals')->default(true)->after('response_requested');
            $table->boolean('hide_attendees')->default(false)->after('allow_new_time_proposals');
            $table->string('importance', 20)->default('normal')->after('hide_attendees');
            $table->string('sensitivity', 20)->default('normal')->after('importance');
            $table->string('show_as', 40)->default('busy')->after('sensitivity');
            $table->json('locations')->nullable()->after('location');
            $table->boolean('is_online_meeting')->default(false)->after('locations');
            $table->string('online_meeting_provider', 40)->default('unknown')->after('is_online_meeting');
            $table->json('online_meeting')->nullable()->after('online_meeting_provider');
            $table->json('recurrence')->nullable()->after('online_meeting');
            $table->json('response_status')->nullable()->after('recurrence');
            $table->json('organizer')->nullable()->after('response_status');
            $table->boolean('is_organizer')->nullable()->after('organizer');
        });
    }

    public function down(): void
    {
        Schema::table('calendar_event_read_models', function (Blueprint $table): void {
            $table->dropColumn([
                'description_format',
                'response_requested',
                'allow_new_time_proposals',
                'hide_attendees',
                'importance',
                'sensitivity',
                'show_as',
                'locations',
                'is_online_meeting',
                'online_meeting_provider',
                'online_meeting',
                'recurrence',
                'response_status',
                'organizer',
                'is_organizer',
            ]);
        });
    }
};
