<?php

namespace App\Http\Requests\Events;

use App\Application\DTOs\ForwardCalendarEventInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ForwardCalendarEventRequest extends FormRequest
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
            'recipients' => ['required', 'array', 'min:1'],
            'recipients.*.email' => ['required', 'email', 'max:190'],
            'recipients.*.name' => ['sometimes', 'nullable', 'string', 'max:190'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $recipients = $this->input('recipients');

            if (! is_array($recipients)) {
                return;
            }

            $seen = [];

            foreach ($recipients as $index => $recipient) {
                if (! is_array($recipient)) {
                    continue;
                }

                $email = $this->normalizeEmail($recipient['email'] ?? null);

                if ($email === null) {
                    continue;
                }

                if (isset($seen[$email])) {
                    $validator->errors()->add("recipients.{$index}.email", 'Forward recipients must not contain duplicate emails.');

                    continue;
                }

                $seen[$email] = true;
            }
        });
    }

    public function toInput(): ForwardCalendarEventInput
    {
        $validated = $this->validated();

        return new ForwardCalendarEventInput(
            comment: $validated['comment'] ?? null,
            recipients: $validated['recipients'],
            ownerEmail: $validated['owner_email'] ?? null,
        );
    }

    private function normalizeEmail(mixed $email): ?string
    {
        if (! is_string($email)) {
            return null;
        }

        $normalized = mb_strtolower(trim($email));

        return $normalized !== '' ? $normalized : null;
    }
}
