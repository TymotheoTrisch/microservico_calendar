<?php

use App\Domain\CalendarAccount\Entities\CalendarAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('calendar_accounts')->update([
            'source_system' => CalendarAccount::GENERAL_SOURCE_SYSTEM,
        ]);
    }

    public function down(): void
    {
        // A origem funcional antiga da conta nao e recuperavel com seguranca.
    }
};
