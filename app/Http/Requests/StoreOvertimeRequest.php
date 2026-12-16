<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOvertimeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Any active authenticated user role can submit an overtime request.
        return $this->user() !== null && (bool) $this->user()->is_active;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'overtime_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'overtime_date.required' => 'Tanggal lembur wajib diisi.',
            'start_time.required' => 'Jam mulai lembur wajib diisi.',
            'start_time.date_format' => 'Format jam mulai lembur harus HH:MM.',
            'end_time.required' => 'Jam selesai lembur wajib diisi.',
            'end_time.date_format' => 'Format jam selesai lembur harus HH:MM.',
            'reason.required' => 'Alasan / uraian pekerjaan lembur wajib diisi.',
            'reason.min' => 'Uraian pekerjaan lembur minimal 5 karakter.',
            'attachment.mimes' => 'Lampiran hanya menerima JPG, PNG, WebP, atau PDF.',
            'attachment.max' => 'Ukuran berkas lampiran maksimal 4 MB.',
        ];
    }
}
