<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GetAdminEventTelemetryRequest extends FormRequest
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
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'include_payload' => ['sometimes', Rule::in(['true', 'false', '1', '0', true, false, 1, 0])],
            'include_audit' => ['sometimes', Rule::in(['true', 'false', '1', '0', true, false, 1, 0])],
            'include_errors' => ['sometimes', Rule::in(['true', 'false', '1', '0', true, false, 1, 0])],
        ];
    }
}
