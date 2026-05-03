<?php

namespace App\Http\Requests\Events;

use App\Application\DTOs\RespondToCalendarEventInput;
use App\Http\Requests\Events\Concerns\ValidatesCalendarEventInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RespondToCalendarEventRequest extends FormRequest
{
    use ValidatesCalendarEventInput;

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
            'action' => ['required', 'string', Rule::in(['accept', 'decline', 'tentative'])],
            'comment' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'send_response' => ['sometimes', 'boolean'],
            'proposed_new_time' => ['sometimes', 'array'],
            'proposed_new_time.starts_at' => ['required_with:proposed_new_time', 'date'],
            'proposed_new_time.ends_at' => ['required_with:proposed_new_time', 'date', 'after:proposed_new_time.starts_at'],
            'proposed_new_time.timezone' => ['required_with:proposed_new_time', 'string', 'max:100', $this->ianaTimezoneRule()],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $validated = $this->validated();

            if (
                ($validated['action'] ?? null) === 'accept'
                && array_key_exists('proposed_new_time', $validated)
            ) {
                $validator->errors()->add(
                    'proposed_new_time',
                    'Proposed new time is only supported for decline and tentative responses.',
                );
            }
        });
    }

    public function toInput(): RespondToCalendarEventInput
    {
        $validated = $this->validated();

        return new RespondToCalendarEventInput(
            action: $validated['action'],
            comment: $validated['comment'] ?? null,
            sendResponse: (bool) ($validated['send_response'] ?? true),
            proposedNewTime: $validated['proposed_new_time'] ?? null,
            ownerEmail: $validated['owner_email'] ?? null,
        );
    }
}
