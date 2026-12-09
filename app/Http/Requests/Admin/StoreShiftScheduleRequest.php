<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShiftScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isManagement() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $targetMode = $this->resolvedTargetMode();

        return [
            'target_mode' => ['nullable', 'string', Rule::in(['division', 'employee'])],
            'divisions' => [
                Rule::requiredIf($targetMode === 'division'),
                'array',
                'min:1',
            ],
            'divisions.*' => ['required', 'string', 'max:100'],
            'user_id' => [
                Rule::requiredIf($targetMode === 'employee'),
                'nullable',
                'integer',
                'exists:users,id',
            ],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'skip_weekends' => ['nullable', 'boolean'],
            'days_of_week' => ['nullable', 'array'],
            'days_of_week.*' => ['integer', 'between:1,7'],
        ];
    }

    public function resolvedTargetMode(): string
    {
        $mode = strtolower(trim((string) $this->input('target_mode', '')));
        if ($mode === 'division' || $mode === 'employee') {
            return $mode;
        }

        if (is_array($this->input('divisions')) && count($this->input('divisions')) > 0) {
            return 'division';
        }

        return 'employee';
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'divisions.required' => 'Pilih minimal satu divisi target jadwal shift.',
            'divisions.min' => 'Pilih minimal satu divisi target jadwal shift.',
            'user_id.required' => 'Pilih karyawan target jadwal shift.',
            'shift_id.required' => 'Pilih shift kerja terlebih dahulu.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'end_date.required' => 'Tanggal selesai wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
        ];
    }
}
