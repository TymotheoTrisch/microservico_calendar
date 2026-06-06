<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListAdminOperationsRequest extends FormRequest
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
            'owner_email' => ['sometimes', 'string', 'max:190'],
            'source_system' => ['sometimes', 'string', 'max:100'],
            'provider' => ['sometimes', 'string', 'max:100'],
            'team_code' => ['sometimes', 'string', 'max:190'],
            'sector_code' => ['sometimes', 'string', 'max:190'],
            'organization_resolution_status' => ['sometimes', 'string', 'max:40'],
            'calendar_account_id' => ['sometimes', 'uuid'],
            'consumer_id' => ['sometimes', 'string', 'max:120'],
            'status' => ['sometimes', 'string', 'max:60'],
            'job_type' => ['sometimes', 'string', 'max:120'],
            'operation_type' => ['sometimes', 'string', 'max:120'],
            'entity_type' => ['sometimes', 'string', 'max:120'],
            'entity_id' => ['sometimes', 'string', 'max:191'],
            'error_code' => ['sometimes', 'string', 'max:120'],
            'request_id' => ['sometimes', 'uuid'],
            'correlation_id' => ['sometimes', 'uuid'],
            'retryable' => ['sometimes', Rule::in(['true', 'false', '1', '0', true, false, 1, 0])],
            'include_deleted' => ['sometimes', Rule::in(['true', 'false', '1', '0', true, false, 1, 0])],
            'search' => ['sometimes', 'string', 'max:190'],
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

        foreach (['owner_email', 'team_code', 'sector_code'] as $key) {
            if (isset($validated[$key]) && is_string($validated[$key])) {
                $validated[$key] = mb_strtolower(trim($validated[$key]));
            }
        }

        $validated['include_deleted'] = $this->boolean('include_deleted', false);

        if ($this->has('retryable')) {
            $validated['retryable'] = $this->boolean('retryable');
        }

        $validated['page'] = max(1, (int) ($validated['page'] ?? 1));
        $validated['per_page'] = max(1, min(100, (int) ($validated['per_page'] ?? 25)));

        return $validated;
    }
}
