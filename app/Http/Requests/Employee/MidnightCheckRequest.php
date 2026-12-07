<?php

namespace App\Http\Requests\Employee;

class MidnightCheckRequest extends AttendanceCaptureRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'slot' => ['required', 'integer', 'in:1,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'slot.required' => 'Slot Absen Tengah Malam (1 atau 2) wajib dipilih.',
            'slot.in' => 'Slot Absen Tengah Malam hanya menerima nilai 1 atau 2.',
        ];
    }
}
