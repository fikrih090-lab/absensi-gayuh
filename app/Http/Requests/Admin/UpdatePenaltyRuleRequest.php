<?php

namespace App\Http\Requests\Admin;

use App\Models\PenaltyRule;
use Illuminate\Validation\Rule;

class UpdatePenaltyRuleRequest extends BasePenaltyRuleRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var PenaltyRule|null $rule */
        $rule = $this->route('penaltyRule');

        return array_merge([
            'code' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/i', Rule::unique('penalty_rules', 'code')->ignore($rule?->id)],
        ], $this->sharedRules());
    }
}
