<?php

namespace App\Domain\CalendarEvent\Policies;

final class ReconciliationRepairPolicy
{
    private const ACTION_BY_CODE = [
        'failed_operation' => 'reprocess_failed_job',
        'sync_checkpoint_expired' => 'run_full_sync',
        'graph_payload_limited' => 'rehydrate_event',
        'external_event_incomplete' => 'rehydrate_event',
    ];

    private const MIN_SEVERITY_BY_CODE = [
        'failed_operation' => 'error',
        'sync_checkpoint_expired' => 'error',
        'graph_payload_limited' => 'warning',
        'external_event_incomplete' => 'warning',
    ];

    private const SEVERITY_RANK = [
        'info' => 0,
        'warning' => 1,
        'error' => 2,
        'critical' => 3,
    ];

    /**
     * @param  array<string, mixed>  $finding
     * @return array{auto_repairable: bool, safe_to_run: bool, manual_review: bool, allowed_action: string|null, reason: string|null}
     */
    public function evaluateArray(array $finding): array
    {
        return $this->evaluate(
            code: (string) ($finding['code'] ?? $finding['finding_code'] ?? ''),
            severity: (string) ($finding['severity'] ?? 'info'),
            recommendedAction: $finding['recommended_action'] ?? null,
            candidateAutoRepairable: (bool) ($finding['auto_repairable'] ?? false),
            candidateSafeToRun: (bool) ($finding['safe_to_run'] ?? false),
        );
    }

    /**
     * @return array{auto_repairable: bool, safe_to_run: bool, manual_review: bool, allowed_action: string|null, reason: string|null}
     */
    public function evaluate(
        string $code,
        string $severity,
        mixed $recommendedAction,
        bool $candidateAutoRepairable,
        bool $candidateSafeToRun,
    ): array {
        $manualOnly = (array) config('services.reconciliation.manual_only_codes', []);
        $enabledCodes = (array) config('services.reconciliation.auto_repair_codes', []);
        $allowedAction = self::ACTION_BY_CODE[$code] ?? null;

        if (in_array($code, $manualOnly, true) || $allowedAction === null) {
            return $this->decision(false, false, true, null, 'Finding exige revisao manual.');
        }

        if (! in_array($code, $enabledCodes, true)) {
            return $this->decision(false, false, true, $allowedAction, 'Finding nao esta habilitado na politica de auto-repair.');
        }

        if (! $candidateAutoRepairable || ! $candidateSafeToRun) {
            return $this->decision(false, false, true, $allowedAction, 'Finding nao trouxe evidencias suficientes para reparo seguro.');
        }

        if ((string) $recommendedAction !== $allowedAction) {
            return $this->decision(false, false, true, $allowedAction, 'Acao recomendada nao coincide com a politica central.');
        }

        $minimum = self::MIN_SEVERITY_BY_CODE[$code] ?? 'critical';

        if ((self::SEVERITY_RANK[$severity] ?? 0) < (self::SEVERITY_RANK[$minimum] ?? 3)) {
            return $this->decision(false, false, true, $allowedAction, 'Severidade abaixo do minimo para auto-repair.');
        }

        return $this->decision(true, true, false, $allowedAction, null);
    }

    /**
     * @return array{auto_repairable: bool, safe_to_run: bool, manual_review: bool, allowed_action: string|null, reason: string|null}
     */
    private function decision(bool $autoRepairable, bool $safeToRun, bool $manualReview, ?string $allowedAction, ?string $reason): array
    {
        return [
            'auto_repairable' => $autoRepairable,
            'safe_to_run' => $safeToRun,
            'manual_review' => $manualReview,
            'allowed_action' => $allowedAction,
            'reason' => $reason,
        ];
    }
}
