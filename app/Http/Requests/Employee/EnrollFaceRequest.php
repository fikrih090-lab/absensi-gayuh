<?php

namespace App\Http\Requests\Employee;

use Illuminate\Foundation\Http\FormRequest;

class EnrollFaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canPerformAttendance() ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'descriptors' => ['required', 'array', 'min:1', 'max:3'],
            'descriptors.*' => ['required', 'array', 'size:128'],
            'descriptors.*.*' => ['required', 'numeric'],
            'liveness_status' => ['required', 'string', 'in:verified'],
            'liveness_challenges' => ['required', 'string', 'max:120'],
            'liveness_score' => ['required', 'integer', 'min:60', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'descriptors.required' => 'Data pemindaian wajah wajib tersedia.',
            'descriptors.min' => 'Minimal 1 sampel wajah diperlukan.',
            'liveness_status.in' => 'Lakukan verifikasi gerakan singkat terlebih dahulu sebelum menyimpan data wajah.',
        ];
    }
}
