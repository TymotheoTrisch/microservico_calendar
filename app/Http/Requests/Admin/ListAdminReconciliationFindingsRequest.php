<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListAdminReconciliationFindingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::in(['open', 'running_action', 'resolved', 'ignored', 'failed_repair', 'reopened'])],
            'severity' => ['sometimes', Rule::in(['info', 'warning', 'error', 'critical'])],
            'owner_email' => ['sometimes', 'string', 'max:190'],
            'calendar_account_id' => ['sometimes', 'uuid'],
            'calendar_event_id' => ['sometimes', 'uuid'],
            'finding_code' => ['sometimes', 'string', 'max:120'],
            'recommended_action' => ['sometimes', 'string', 'max:120'],
            'only_auto_repairable' => ['sometimes', 'boolean'],
            'manual_review_only' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $validated = $this->validated();

        if (isset($validated['owner_email']) && is_string($validated['owner_email'])) {
            $validated['owner_email'] = mb_strtolower(trim($validated['owner_email']));
        }

        $validated['page'] = max(1, (int) ($validated['page'] ?? 1));
        $validated['per_page'] = max(1, min(100, (int) ($validated['per_page'] ?? 25)));
        $validated['only_auto_repairable'] = (bool) ($validated['only_auto_repairable'] ?? false);
        $validated['manual_review_only'] = (bool) ($validated['manual_review_only'] ?? false);

        return $validated;
    }
}
