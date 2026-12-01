<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttendancePhotoService
{
    public function storeWebp(UploadedFile $photo, ?CarbonInterface $timestamp = null): string
    {
        $realPath = $photo->getRealPath();

        if ($realPath === false || ! is_readable($realPath)) {
            throw ValidationException::withMessages([
                'photo' => 'Berkas foto selfie tidak dapat dibaca. Ambil foto ulang.',
            ]);
        }

        $imageInfo = @getimagesize($realPath);

        if ($imageInfo === false || ($imageInfo['mime'] ?? null) !== 'image/webp') {
            throw ValidationException::withMessages([
                'photo' => 'Format foto wajib WebP hasil tangkapan kamera langsung.',
            ]);
        }

        $moment = $timestamp ?? now();
        $directory = sprintf('absensi/%s/%s', $moment->format('Y'), $moment->format('m'));
        $filename = Str::uuid()->toString().'.webp';

        // Store on private local disk; served only via authenticated MediaController.
        $storedPath = Storage::disk('local')->putFileAs($directory, $photo, $filename);

        if ($storedPath === false) {
            throw ValidationException::withMessages([
                'photo' => 'Gagal menyimpan foto absensi. Coba kembali.',
            ]);
        }

        return $storedPath;
    }

    public function deleteQuietly(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk('local')->delete($path);
            Storage::disk('public')->delete($path);
        }
    }
}
