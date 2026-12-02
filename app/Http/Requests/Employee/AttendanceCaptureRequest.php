<?php

namespace App\Http\Requests\Employee;

use Illuminate\Foundation\Http\FormRequest;

abstract class AttendanceCaptureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canPerformAttendance() ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0', 'max:100'],
            'photo' => ['required', 'file', 'mimes:webp', 'max:512'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'latitude.required' => 'Koordinat GPS (latitude) wajib tersedia.',
            'longitude.required' => 'Koordinat GPS (longitude) wajib tersedia.',
            'accuracy.required' => 'Nilai akurasi GPS wajib dikirim.',
            'accuracy.max' => 'Akurasi GPS terlalu rendah (> 100 meter). Aktifkan GPS di area terbuka.',
            'photo.required' => 'Foto selfie langsung dari kamera wajib diambil.',
            'photo.mimes' => 'Foto absensi wajib berformat WebP hasil tangkapan kamera langsung.',
            'photo.max' => 'Ukuran foto selfie melebihi batas maksimal 512 KB.',
        ];
    }
}
