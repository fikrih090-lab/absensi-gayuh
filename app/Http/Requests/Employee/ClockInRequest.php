<?php

namespace App\Http\Requests\Employee;

class ClockInRequest extends AttendanceCaptureRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'shift_id.integer' => 'Pilihan shift tidak valid.',
            'shift_id.exists' => 'Shift kerja yang dipilih tidak ditemukan.',
        ];
    }
}
