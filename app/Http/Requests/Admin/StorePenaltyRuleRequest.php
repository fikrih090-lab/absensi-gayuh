<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

class StorePenaltyRuleRequest extends BasePenaltyRuleRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'code' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/i', Rule::unique('penalty_rules', 'code')],
        ], $this->sharedRules());
    }
}
