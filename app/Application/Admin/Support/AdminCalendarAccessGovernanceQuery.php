<?php

namespace App\Application\Admin\Support;

use App\Application\Admin\DTOs\AdminActor;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;

final class AdminCalendarAccessGovernanceQuery
{
    private const GOVERNANCE_ENTRY_LIMIT = 25;

    public function __construct(
        private readonly AdminCalendarAccountScopeResolver $scope,
        private readonly AdminCalendarAccessProfileService $profiles,
        private readonly AdminCalendarAccessReadModelMapper $readModels,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function accountGovernance(
        CalendarAccountModel $targetAccount,
        ?AdminActor $actor = null,
        ?iterable $operatorAccounts = null,
        int $entryLimit = self::GOVERNANCE_ENTRY_LIMIT,
    ): array {
        $accounts = $operatorAccounts ?? CalendarAccountModel::query()
            ->with('accessProfile')
            ->where('panel_access_enabled', true)
            ->where('panel_access_status', 'active')
            ->orderBy('owner_email')
            ->get();
        $readers = [];
        $writers = [];
        $readersTotal = 0;
        $writersTotal = 0;

        foreach ($accounts as $account) {
            $access = $this->scope->accessForCalendarAccount($account, $targetAccount);

            if ($access['can_read']) {
                $readersTotal++;

                if (count($readers) < $entryLimit) {
                    $readers[] = $access;
                }
            }

            if ($access['can_write']) {
                $writersTotal++;

                if (count($writers) < $entryLimit) {
                    $writers[] = $access;
                }
            }
        }

        return [
            'current_operator_access' => $this->scope->currentOperatorAccess($targetAccount, $actor),
            'current_admin' => [
                'can_read' => $this->scope->canReadAccount((string) $targetAccount->getAttribute('id'), $actor),
                'can_write' => $this->scope->canWriteAccount((string) $targetAccount->getAttribute('id'), $actor),
                'reason' => $this->scope->accessReasonForActor($targetAccount, $actor),
            ],
            'readers' => $readers,
            'writers' => $writers,
            'readers_total' => $readersTotal,
            'writers_total' => $writersTotal,
            'entries_truncated' => $readersTotal > count($readers) || $writersTotal > count($writers),
            'panel_access' => [
                'enabled' => (bool) $targetAccount->getAttribute('panel_access_enabled'),
                'status' => (string) ($targetAccount->getAttribute('panel_access_status') ?: 'active'),
                'profile' => $this->readModels->serializeProfile($this->profiles->profileForAccount($targetAccount)),
                'notes' => $targetAccount->getAttribute('panel_access_notes'),
                'last_panel_login_at' => $targetAccount->getAttribute('last_panel_login_at'),
            ],
            'model' => 'Governanca aplicada em calendar_accounts.panel_access_enabled + calendar_accounts.calendar_access_profile_id. Admin users ficam restritos a acesso local/bootstrap tecnico.',
        ];
    }
}
