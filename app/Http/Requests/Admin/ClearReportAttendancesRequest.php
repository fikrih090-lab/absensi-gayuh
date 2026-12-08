<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClearReportAttendancesRequest extends FormRequest
{
    public const string CONFIRMATION_KEYWORD = 'KONFIRMASI HAPUS';

    public function authorize(): bool
    {
        return $this->user()?->canManageAttendanceReports() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'scope' => ['required', 'string', Rule::in(['filtered', 'all'])],
            'confirm_irreversible' => ['accepted'],
            'confirm_keyword' => [
                'required',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (strtoupper(trim((string) $value)) !== self::CONFIRMATION_KEYWORD) {
                        $fail('Kata kunci konfirmasi tidak sesuai. Ketik tepat: '.self::CONFIRMATION_KEYWORD);
                    }
                },
            ],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'division' => ['nullable', 'string', 'max:100'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'condition' => ['nullable', 'string', Rule::in(['all', 'missing_clock_out'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'scope.required' => 'Pilih cakupan penghapusan data rekap.',
            'confirm_irreversible.accepted' => 'Anda wajib mencentang persetujuan bahwa penghapusan bersifat permanen.',
            'confirm_keyword.required' => 'Ketik kata kunci '.self::CONFIRMATION_KEYWORD.' untuk melanjutkan.',
        ];
    }
}
