<?php

namespace App\Http\Requests\Events\Concerns;

use DateTimeImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesEventRecurrence
{
    /**
     * @return array<string, mixed>
     */
    protected function recurrenceRules(): array
    {
        return [
            'recurrence' => ['sometimes', 'nullable', 'array'],
            'recurrence.pattern' => ['required_with:recurrence', 'array'],
            'recurrence.pattern.type' => [
                'required_with:recurrence.pattern',
                'string',
                Rule::in($this->allowedRecurrencePatternTypes()),
            ],
            'recurrence.pattern.interval' => ['required_with:recurrence.pattern', 'integer', 'min:1'],
            'recurrence.pattern.month' => ['sometimes', 'integer', 'between:1,12'],
            'recurrence.pattern.day_of_month' => ['sometimes', 'integer', 'between:1,31'],
            'recurrence.pattern.days_of_week' => ['sometimes', 'array'],
            'recurrence.pattern.days_of_week.*' => ['string', Rule::in($this->allowedRecurrenceWeekDays())],
            'recurrence.pattern.first_day_of_week' => ['sometimes', 'nullable', 'string', Rule::in($this->allowedRecurrenceWeekDays())],
            'recurrence.pattern.index' => ['sometimes', 'nullable', 'string', Rule::in($this->allowedRecurrenceIndexes())],
            'recurrence.range' => ['required_with:recurrence', 'array'],
            'recurrence.range.type' => [
                'required_with:recurrence.range',
                'string',
                Rule::in($this->allowedRecurrenceRangeTypes()),
            ],
            'recurrence.range.start_date' => ['required_with:recurrence.range', 'date_format:Y-m-d'],
            'recurrence.range.end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'recurrence.range.number_of_occurrences' => ['sometimes', 'integer', 'min:1'],
            'recurrence.range.recurrence_time_zone' => ['sometimes', 'nullable', 'string', 'max:100', $this->ianaTimezoneRule()],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $recurrence
     * @return array<string, mixed>|null
     */
    protected function normalizeRecurrence(?array $recurrence): ?array
    {
        if ($recurrence === null) {
            return null;
        }

        $pattern = is_array($recurrence['pattern'] ?? null) ? $recurrence['pattern'] : [];
        $range = is_array($recurrence['range'] ?? null) ? $recurrence['range'] : [];

        return [
            'pattern' => array_filter([
                'type' => $pattern['type'] ?? null,
                'interval' => $pattern['interval'] ?? null,
                'month' => $pattern['month'] ?? null,
                'day_of_month' => $pattern['day_of_month'] ?? null,
                'days_of_week' => $pattern['days_of_week'] ?? null,
                'first_day_of_week' => $pattern['first_day_of_week'] ?? null,
                'index' => $pattern['index'] ?? null,
            ], static fn (mixed $value): bool => $value !== null),
            'range' => array_filter([
                'type' => $range['type'] ?? null,
                'start_date' => $range['start_date'] ?? null,
                'end_date' => $range['end_date'] ?? null,
                'number_of_occurrences' => $range['number_of_occurrences'] ?? null,
                'recurrence_time_zone' => $range['recurrence_time_zone'] ?? null,
            ], static fn (mixed $value): bool => $value !== null),
        ];
    }

    protected function validateRecurrencePayload(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $validated = $validator->validated();
            $recurrence = $validated['recurrence'] ?? null;

            if (! is_array($recurrence)) {
                return;
            }

            $pattern = is_array($recurrence['pattern'] ?? null) ? $recurrence['pattern'] : [];
            $range = is_array($recurrence['range'] ?? null) ? $recurrence['range'] : [];
            $patternType = is_string($pattern['type'] ?? null) ? trim($pattern['type']) : '';
            $rangeType = is_string($range['type'] ?? null) ? trim($range['type']) : '';

            if ($patternType !== '') {
                if (! array_key_exists('interval', $pattern) || ! is_int($pattern['interval']) || $pattern['interval'] < 1) {
                    $validator->errors()->add(
                        'recurrence.pattern.interval',
                        'The recurrence.pattern.interval field is required and must be an integer greater than 0.',
                    );
                }

                if (in_array($patternType, ['weekly', 'relative_monthly', 'relative_yearly'], true)) {
                    $daysOfWeek = $pattern['days_of_week'] ?? null;

                    if (! is_array($daysOfWeek) || $daysOfWeek === []) {
                        $validator->errors()->add(
                            'recurrence.pattern.days_of_week',
                            'The recurrence.pattern.days_of_week field is required for the selected recurrence pattern type.',
                        );
                    }
                }

                if (in_array($patternType, ['absolute_monthly', 'absolute_yearly'], true)) {
                    $dayOfMonth = $pattern['day_of_month'] ?? null;

                    if (! is_int($dayOfMonth) || $dayOfMonth < 1 || $dayOfMonth > 31) {
                        $validator->errors()->add(
                            'recurrence.pattern.day_of_month',
                            'The recurrence.pattern.day_of_month field is required for the selected recurrence pattern type.',
                        );
                    }
                }

                if (in_array($patternType, ['absolute_yearly', 'relative_yearly'], true)) {
                    $month = $pattern['month'] ?? null;

                    if (! is_int($month) || $month < 1 || $month > 12) {
                        $validator->errors()->add(
                            'recurrence.pattern.month',
                            'The recurrence.pattern.month field is required for the selected recurrence pattern type.',
                        );
                    }
                }

                if (in_array($patternType, ['relative_monthly', 'relative_yearly'], true)) {
                    $index = is_string($pattern['index'] ?? null) ? trim($pattern['index']) : '';

                    if ($index === '') {
                        $validator->errors()->add(
                            'recurrence.pattern.index',
                            'The recurrence.pattern.index field is required for the selected recurrence pattern type.',
                        );
                    }
                }
            }

            if ($rangeType !== '') {
                $startDate = is_string($range['start_date'] ?? null) ? trim($range['start_date']) : '';

                if ($startDate === '') {
                    $validator->errors()->add(
                        'recurrence.range.start_date',
                        'The recurrence.range.start_date field is required when recurrence is provided.',
                    );
                }

                if ($rangeType === 'end_date') {
                    $endDate = is_string($range['end_date'] ?? null) ? trim($range['end_date']) : '';

                    if ($endDate === '') {
                        $validator->errors()->add(
                            'recurrence.range.end_date',
                            'The recurrence.range.end_date field is required for the selected recurrence range type.',
                        );
                    }

                    if ($startDate !== '' && $endDate !== '') {
                        try {
                            if (new DateTimeImmutable($endDate) < new DateTimeImmutable($startDate)) {
                                $validator->errors()->add(
                                    'recurrence.range.end_date',
                                    'The recurrence.range.end_date field must be on or after recurrence.range.start_date.',
                                );
                            }
                        } catch (\Throwable) {
                            // The date_format rules report malformed dates.
                        }
                    }
                }

                if ($rangeType === 'numbered') {
                    $numberOfOccurrences = $range['number_of_occurrences'] ?? null;

                    if (! is_int($numberOfOccurrences) || $numberOfOccurrences < 1) {
                        $validator->errors()->add(
                            'recurrence.range.number_of_occurrences',
                            'The recurrence.range.number_of_occurrences field is required for the selected recurrence range type.',
                        );
                    }
                }
            }
        });
    }

    /**
     * @return \Closure(string, mixed, \Closure(string): void): void
     */
    abstract protected function ianaTimezoneRule(): \Closure;

    /**
     * @return array<int, string>
     */
    private function allowedRecurrencePatternTypes(): array
    {
        return [
            'daily',
            'weekly',
            'absolute_monthly',
            'relative_monthly',
            'absolute_yearly',
            'relative_yearly',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function allowedRecurrenceRangeTypes(): array
    {
        return ['end_date', 'no_end', 'numbered'];
    }

    /**
     * @return array<int, string>
     */
    private function allowedRecurrenceWeekDays(): array
    {
        return ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    }

    /**
     * @return array<int, string>
     */
    private function allowedRecurrenceIndexes(): array
    {
        return ['first', 'second', 'third', 'fourth', 'last'];
    }

}
