<?php

namespace App\Http\Requests\Employee;

use App\Services\AttendancePhotoService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

abstract class AttendanceCaptureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canPerformAttendance() ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0', 'max:100'],
            'client_stamped' => ['nullable', 'boolean'],
            'liveness_status' => ['nullable', 'string', 'in:verified,fallback,failed,spoof_suspected'],
            'liveness_challenges' => ['nullable', 'string', 'max:120'],
            'liveness_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'face_descriptor' => ['nullable', 'string', 'max:4096'],
            'photo' => [
                'required',
                'file',
                'max:4096',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile || ! $value->isValid()) {
                        $fail('Berkas foto selfie tidak valid. Ambil foto ulang.');

                        return;
                    }

                    $realPath = $value->getRealPath();
                    if ($realPath === false || app(AttendancePhotoService::class)->detectAllowedFormat($realPath) === null) {
                        $fail('Format foto absensi wajib berupa gambar WebP, JPEG, PNG, atau HEIC/HEIF dari kamera.');
                    }
                },
            ],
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
            'photo.max' => 'Ukuran foto selfie melebihi batas maksimal 4 MB.',
        ];
    }
}
