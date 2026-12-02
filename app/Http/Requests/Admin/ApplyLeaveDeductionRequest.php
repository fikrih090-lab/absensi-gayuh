<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ApplyLeaveDeductionRequest extends FormRequest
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
        return [
            'leave_deduction_days' => ['required', 'integer', 'min:1', 'max:30'],
            'clear_monetary_amount' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'leave_deduction_days.required' => 'Jumlah hari potong cuti wajib diisi.',
            'leave_deduction_days.min' => 'Minimal potong cuti adalah 1 hari.',
            'leave_deduction_days.max' => 'Maksimal potong cuti adalah 30 hari.',
        ];
    }
}
