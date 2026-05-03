<?php

namespace App\Http\Requests\Events;

use App\Application\DTOs\CancelCalendarEventInput;
use Illuminate\Foundation\Http\FormRequest;

class CancelCalendarEventRequest extends FormRequest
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
            'comment' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    public function toInput(): CancelCalendarEventInput
    {
        $validated = $this->validated();

        return new CancelCalendarEventInput(
            comment: $validated['comment'] ?? null,
            ownerEmail: $validated['owner_email'] ?? null,
        );
    }
}
