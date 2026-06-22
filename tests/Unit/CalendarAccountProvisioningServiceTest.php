<?php

namespace Tests\Unit;

use App\Application\Services\CalendarAccountProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class CalendarAccountProvisioningServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_by_owner_email_persists_registration_governance(): void
    {
        $account = app(CalendarAccountProvisioningService::class)->createByOwnerEmail(
            ownerEmail: 'New.Account@Example.Test',
            sourceSystem: 'calendar_global',
            calendarAccessProfileCode: 'global_read_write',
            syncEnabled: true,
            panelAccessEnabled: true,
            panelAccessNotes: 'Cadastro inicial.',
        );

        $this->assertSame('new.account@example.test', $account->ownerEmail);
        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $account->id,
            'source_system' => 'calendar_platform',
            'owner_email' => 'new.account@example.test',
            'sync_enabled' => true,
            'panel_access_enabled' => true,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => DB::table('admin_calendar_access_profiles')->where('code', 'global_read_write')->value('id'),
            'panel_access_notes' => 'Cadastro inicial.',
        ]);
    }

    public function test_create_by_owner_email_rejects_existing_account(): void
    {
        $service = app(CalendarAccountProvisioningService::class);
        $service->createByOwnerEmail(
            ownerEmail: 'duplicate@example.test',
            sourceSystem: 'calendar_global',
            calendarAccessProfileCode: 'own_read_write',
            syncEnabled: true,
            panelAccessEnabled: false,
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('calendar_account_already_exists');

        $service->createByOwnerEmail(
            ownerEmail: 'duplicate@example.test',
            sourceSystem: 'calendar_global',
            calendarAccessProfileCode: 'own_read_write',
            syncEnabled: true,
            panelAccessEnabled: false,
        );
    }
}
