<?php

namespace App\Http\Requests\Events\Concerns;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Validation\Validator;

trait ValidatesCalendarEventInput
{
    /**
     * @return \Closure(string, mixed, \Closure(string): void): void
     */
    protected function ianaTimezoneRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value) || ! in_array($value, DateTimeZone::listIdentifiers(), true)) {
                $fail("The {$attribute} field must be a valid IANA timezone identifier.");
            }
        };
    }

    protected function validateCalendarEventInput(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $validated = $validator->validated();

            $this->validateDateOrder($validator, $validated);
            $this->validateAllDayConsistency($validator, $validated);
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function validateDateOrder(Validator $validator, array $validated): void
    {
        if (! is_string($validated['starts_at'] ?? null) || ! is_string($validated['ends_at'] ?? null)) {
            return;
        }

        try {
            $startsAt = new DateTimeImmutable($validated['starts_at']);
            $endsAt = new DateTimeImmutable($validated['ends_at']);
        } catch (\Throwable) {
            return;
        }

        if ($endsAt <= $startsAt) {
            $validator->errors()->add('ends_at', 'The ends_at field must be after starts_at.');
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function validateAllDayConsistency(Validator $validator, array $validated): void
    {
        if (($validated['is_all_day'] ?? null) !== true) {
            return;
        }

        if (! is_string($validated['starts_at'] ?? null) || ! is_string($validated['ends_at'] ?? null)) {
            return;
        }

        $timezone = is_string($validated['timezone'] ?? null) ? $validated['timezone'] : 'UTC';

        if (! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            return;
        }

        try {
            $zone = new DateTimeZone($timezone);
            $startsAt = (new DateTimeImmutable($validated['starts_at']))->setTimezone($zone);
            $endsAt = (new DateTimeImmutable($validated['ends_at']))->setTimezone($zone);
        } catch (\Throwable) {
            return;
        }

        if ($startsAt->format('H:i:s') !== '00:00:00' || $endsAt->format('H:i:s') !== '00:00:00') {
            $validator->errors()->add(
                'is_all_day',
                'All-day events must start and end at midnight in the event timezone.',
            );
        }
    }
}
