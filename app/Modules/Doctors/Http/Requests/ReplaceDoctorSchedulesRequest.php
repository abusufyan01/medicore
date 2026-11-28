<?php

declare(strict_types=1);

namespace App\Modules\Doctors\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReplaceDoctorSchedulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'schedules' => ['required', 'array'],
            'schedules.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'schedules.*.start_time' => ['required', 'date_format:H:i'],
            'schedules.*.end_time' => ['required', 'date_format:H:i'],
            'schedules.*.slot_duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:5', 'max:120'],
            'schedules.*.is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var mixed $rawSchedules */
            $rawSchedules = $this->input('schedules', []);
            if (! is_array($rawSchedules)) {
                return;
            }

            /** @var array<int, array<string, mixed>> $schedules */
            $schedules = $rawSchedules;

            /** @var array<int, list<array{start: string, end: string, index: int}>> $byDay */
            $byDay = [];

            foreach ($schedules as $index => $item) {
                $day = (int) ($item['day_of_week'] ?? -1);
                $start = (string) ($item['start_time'] ?? '');
                $end = (string) ($item['end_time'] ?? '');

                if ($start !== '' && $end !== '' && $end <= $start) {
                    $validator->errors()->add(
                        "schedules.{$index}.end_time",
                        'End time must be after start time.'
                    );

                    continue;
                }

                if ($day >= 0 && $day <= 6 && $start !== '' && $end !== '') {
                    $byDay[$day][] = ['start' => $start, 'end' => $end, 'index' => (int) $index];
                }
            }

            foreach ($byDay as $blocks) {
                usort($blocks, fn (array $a, array $b): int => strcmp($a['start'], $b['start']));

                $count = count($blocks);
                for ($i = 1; $i < $count; $i++) {
                    if ($blocks[$i]['start'] < $blocks[$i - 1]['end']) {
                        $idx = $blocks[$i]['index'];
                        $validator->errors()->add(
                            "schedules.{$idx}.start_time",
                            'Schedule block overlaps with another shift on the same day.'
                        );
                    }
                }
            }
        });
    }
}
