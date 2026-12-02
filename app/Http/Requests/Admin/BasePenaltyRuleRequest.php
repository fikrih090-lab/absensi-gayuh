<?php

namespace App\Http\Requests\Admin;

use App\Enums\PenaltyRuleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class BasePenaltyRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isManagement() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function sharedRules(): array
    {
        return [
            'rule_type' => ['required', Rule::in(PenaltyRuleType::values())],
            'sanction_mode' => ['nullable', Rule::in(['monetary', 'leave', 'both'])],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'min_late_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'max_late_minutes' => ['nullable', 'integer', 'min:1', 'max:1440', 'gte:min_late_minutes'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'max_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'leave_deduction_days' => ['nullable', 'integer', 'min:0', 'max:30'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $mode = (string) $this->input('sanction_mode', '');
                $amount = (float) ($this->input('amount') ?? 0);
                $leaveDays = (int) ($this->input('leave_deduction_days') ?? 0);

                if ($mode === 'leave') {
                    if ($leaveDays < 1) {
                        $validator->errors()->add('leave_deduction_days', 'Jumlah potong cuti wajib minimal 1 hari.');
                    }

                    return;
                }

                if ($mode === 'both') {
                    if ($amount <= 0) {
                        $validator->errors()->add('amount', 'Nominal denda wajib lebih dari Rp 0.');
                    }
                    if ($leaveDays < 1) {
                        $validator->errors()->add('leave_deduction_days', 'Jumlah potong cuti wajib minimal 1 hari.');
                    }

                    return;
                }

                if ($mode === 'monetary') {
                    if ($amount <= 0) {
                        $validator->errors()->add('amount', 'Nominal denda wajib lebih dari Rp 0.');
                    }

                    return;
                }

                if ($amount <= 0 && $leaveDays <= 0) {
                    $validator->errors()->add('amount', 'Isi nominal denda lebih dari Rp 0 atau tentukan potong cuti minimal 1 hari.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Kode aturan hanya boleh berisi huruf, angka, garis bawah, atau tanda hubung.',
            'code.unique' => 'Kode aturan denda sudah digunakan.',
            'max_late_minutes.gte' => 'Batas menit maksimal harus lebih besar atau sama dengan batas minimal.',
            'leave_deduction_days.max' => 'Potongan cuti maksimal 30 hari.',
        ];
    }
}
