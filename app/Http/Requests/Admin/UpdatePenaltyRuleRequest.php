<?php

namespace App\Http\Requests\Admin;

use App\Enums\PenaltyRuleType;
use App\Models\PenaltyRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePenaltyRuleRequest extends FormRequest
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
        /** @var PenaltyRule|null $rule */
        $rule = $this->route('penaltyRule');

        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/i', Rule::unique('penalty_rules', 'code')->ignore($rule?->id)],
            'rule_type' => ['required', Rule::in(PenaltyRuleType::values())],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'min_late_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'max_late_minutes' => ['nullable', 'integer', 'min:1', 'max:1440', 'gte:min_late_minutes'],
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'max_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'is_active' => ['nullable', 'boolean'],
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
        ];
    }
}
