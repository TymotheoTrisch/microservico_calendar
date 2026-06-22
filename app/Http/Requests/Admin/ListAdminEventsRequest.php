<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListAdminEventsRequest extends FormRequest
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
            'owner_email' => ['sometimes', 'email', 'max:190'],
            'calendar_account_id' => ['sometimes', 'uuid'],
            'source_system' => ['sometimes', 'string', 'max:100'],
            'event_type' => ['sometimes', 'string', 'max:50'],
            'status' => ['sometimes', 'string', 'max:50'],
            'publication_state' => ['sometimes', 'string', 'max:80'],
            'operation_state' => ['sometimes', 'string', 'max:80'],
            'team_code' => ['sometimes', 'string', 'max:80'],
            'sector_code' => ['sometimes', 'string', 'max:80'],
            'organization_resolution_status' => ['sometimes', 'string', 'max:40'],
            'starts_at_from' => ['sometimes', 'date'],
            'starts_at_to' => ['sometimes', 'date'],
            'created_at_from' => ['sometimes', 'date'],
            'created_at_to' => ['sometimes', 'date'],
            'updated_at_from' => ['sometimes', 'date'],
            'updated_at_to' => ['sometimes', 'date'],
            'include_deleted' => ['sometimes', Rule::in(['true', 'false', '1', '0', true, false, 1, 0])],
            'search' => ['sometimes', 'string', 'max:190'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sort' => ['sometimes', Rule::in(['title', 'owner_email', 'starts_at', 'source_system', 'status', 'event_type', 'publication_state', 'team_name'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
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
        $validated['page'] = max(1, (int) ($validated['page'] ?? 1));
        $validated['per_page'] = max(1, min(100, (int) ($validated['per_page'] ?? 25)));
        $validated['sort'] = $validated['sort'] ?? 'starts_at';
        $validated['direction'] = $validated['direction'] ?? 'desc';

        return $validated;
    }
}
