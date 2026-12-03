<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDynamicShiftsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isManagement() ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'shifts' => ['required', 'array', 'min:1'],
            'shifts.*.start_time' => ['required', 'date_format:H:i'],
            'shifts.*.end_time' => ['required', 'date_format:H:i'],
            'shifts.*.late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'shifts.*.is_overnight' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'shifts.required' => 'Data jam 3 shift dinamis wajib dikirim.',
            'shifts.*.start_time.required' => 'Jam mulai setiap shift wajib diisi.',
            'shifts.*.start_time.date_format' => 'Format jam mulai shift harus HH:MM.',
            'shifts.*.end_time.required' => 'Jam selesai setiap shift wajib diisi.',
            'shifts.*.end_time.date_format' => 'Format jam selesai shift harus HH:MM.',
            'shifts.*.late_tolerance_minutes.required' => 'Toleransi keterlambatan wajib diisi.',
            'shifts.*.late_tolerance_minutes.integer' => 'Toleransi keterlambatan harus berupa bilangan bulat.',
            'shifts.*.late_tolerance_minutes.min' => 'Toleransi keterlambatan minimal 0 menit.',
            'shifts.*.late_tolerance_minutes.max' => 'Toleransi keterlambatan maksimal 240 menit.',
        ];
    }
}
