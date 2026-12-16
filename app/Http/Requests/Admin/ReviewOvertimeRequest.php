<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ReviewOvertimeRequest extends FormRequest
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
            'approved_minutes' => ['nullable', 'integer', 'min:15', 'max:960'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
