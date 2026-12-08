<?php

namespace App\Http\Requests\Admin;

use App\Enums\AttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReportAttendanceRequest extends FormRequest
{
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
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'work_date' => ['required', 'date_format:Y-m-d'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'office_id' => ['nullable', 'integer', 'exists:office_locations,id'],
            'clock_in_time' => ['nullable', 'date_format:H:i', 'required_unless:status,absent'],
            'clock_out_time' => ['nullable', 'date_format:H:i'],
            'status' => ['required', 'string', Rule::in(AttendanceStatus::values())],
            'late_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Pilih karyawan terlebih dahulu.',
            'work_date.required' => 'Tanggal kerja wajib diisi.',
            'shift_id.required' => 'Pilih shift kerja terlebih dahulu.',
            'clock_in_time.required_unless' => 'Jam masuk wajib diisi kecuali untuk status Izin/Cuti/Alpha.',
            'clock_in_time.date_format' => 'Format jam masuk harus HH:MM (contoh 08:00).',
            'clock_out_time.date_format' => 'Format jam pulang harus HH:MM (contoh 17:00).',
            'status.required' => 'Status kehadiran wajib dipilih.',
            'notes.max' => 'Catatan maksimal 500 karakter.',
        ];
    }
}
