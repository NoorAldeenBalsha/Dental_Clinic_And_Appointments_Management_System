<?php

namespace App\Http\Requests\Clinic;

use App\Enums\DayOfWeek;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateDoctorSchedulesRequest extends FormRequest
{
    public function authorize(): bool {
        return true;
    }

    public function rules(): array {
        return [
            'schedules' => ['required', 'array', 'min:1'],
            'schedules.*.day_of_week' => ['required', 'integer', Rule::enum(DayOfWeek::class)],
            'schedules.*.start_time' => ['required', 'date_format:H:i'],
            'schedules.*.end_time' => ['required', 'date_format:H:i', 'after:schedules.*.start_time'],
            'schedules.*.is_active' => ['sometimes', 'boolean'],
        ];
    }

    // Ensure submitted shifts on the same day of week do not overlap.
    public function withValidator(Validator $validator): void {
        $validator->after(function (Validator $validator): void {
            $schedules = $this->input('schedules', []);
            if (! is_array($schedules)) {
                return;
            }

            $byDay = [];
            foreach ($schedules as $index => $item) {
                if (! isset($item['day_of_week'], $item['start_time'], $item['end_time'])) {
                    continue;
                }
                $byDay[$item['day_of_week']][] = ['index' => $index, 'start' => $item['start_time'], 'end' => $item['end_time']];
            }

            foreach ($byDay as $shifts) {
                usort($shifts, fn ($a, $b) => strcmp($a['start'], $b['start']));
                for ($i = 1, $count = count($shifts); $i < $count; $i++) {
                    if ($shifts[$i]['start'] < $shifts[$i - 1]['end']) {
                        $validator->errors()->add(
                            "schedules.{$shifts[$i]['index']}.start_time",
                            'Schedule intervals on the same day cannot overlap.'
                        );
                    }
                }
            }
        });
    }
}