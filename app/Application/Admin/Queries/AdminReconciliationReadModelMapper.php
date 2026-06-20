<?php

namespace App\Application\Admin\Queries;

use App\Application\Services\CalendarEventReconciliationService;
use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use App\Infrastructure\Persistence\Models\ReconciliationAlertModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Utils\OperationalDateTimeFormatter;

final readonly class AdminReconciliationReadModelMapper
{
    public function __construct(
        private CalendarEventReconciliationService $reconciliation,
        private OperationalDateTimeFormatter $dateTimeFormatter,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function finding(CalendarEventReconciliationFindingModel $finding, ?SyncJobModel $latestJob = null): array
    {
        $payload = $this->reconciliation->mapFinding($finding);
        $event = $finding->event;
        $account = $finding->account;

        $payload['event'] = $event !== null ? [
            'id' => $event->getAttribute('id'),
            'title' => $event->getAttribute('title'),
            'source_system' => $event->getAttribute('source_system'),
            'status' => $event->getAttribute('status'),
            'starts_at' => optional($event->getAttribute('starts_at'))->toIso8601String(),
            'ends_at' => optional($event->getAttribute('ends_at'))->toIso8601String(),
            'deleted_at' => optional($event->getAttribute('deleted_at'))->toIso8601String(),
        ] : null;
        $payload['account'] = $account !== null ? [
            'id' => $account->getAttribute('id'),
            'owner_email' => $account->getAttribute('owner_email'),
            'source_system' => $account->getAttribute('source_system'),
            'team_code' => $account->getAttribute('team_code'),
            'team_name' => $account->getAttribute('team_name'),
            'sector_code' => $account->getAttribute('sector_code'),
            'sector_name' => $account->getAttribute('sector_name'),
        ] : null;
        $payload['latest_job'] = $latestJob instanceof SyncJobModel ? [
            'id' => $latestJob->getAttribute('id'),
            'job_type' => $latestJob->getAttribute('job_type'),
            'status' => $latestJob->getAttribute('status'),
            'error_code' => $latestJob->getAttribute('error_code'),
            'updated_at' => $this->date($latestJob->getAttribute('updated_at')),
        ] : null;
        $payload['links'] = [
            'event' => $finding->getAttribute('calendar_event_id') ? '/admin/events/'.$finding->getAttribute('calendar_event_id') : null,
            'account' => $finding->getAttribute('calendar_account_id') ? '/admin/graph/accounts?calendar_account_id='.$finding->getAttribute('calendar_account_id') : null,
            'job' => isset($payload['latest_job']['id']) ? '/admin/jobs/'.$payload['latest_job']['id'] : null,
        ];

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function alert(ReconciliationAlertModel $alert): array
    {
        return [
            'id' => $alert->getAttribute('id'),
            'alert_code' => $alert->getAttribute('alert_code'),
            'severity' => $alert->getAttribute('severity'),
            'message' => $alert->getAttribute('message'),
            'status' => $alert->getAttribute('status'),
            'context' => $alert->getAttribute('context') ?? [],
            'created_at' => $this->date($alert->getAttribute('created_at')),
            'acknowledged_at' => $this->date($alert->getAttribute('acknowledged_at')),
            'resolved_at' => $this->date($alert->getAttribute('resolved_at')),
        ];
    }

    public function date(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface || is_string($value)
            ? $this->dateTimeFormatter->format($value)
            : null;
    }
}
