<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AttendancePhotoService
{
    /**
     * @var array<string, string>
     */
    private const array MIME_TO_EXTENSION = [
        'image/webp' => 'webp',
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png' => 'png',
        'image/heic' => 'heic',
        'image/heif' => 'heif',
        'image/heic-sequence' => 'heic',
        'image/heif-sequence' => 'heif',
    ];

    /**
     * @var list<string>
     */
    private const array HEIC_FTYP_BRANDS = [
        'heic',
        'heix',
        'hevc',
        'hevx',
        'mif1',
        'msf1',
    ];

    /**
     * Detect real image format from file magic bytes (supporting WebP, JPEG, PNG, HEIC, HEIF).
     *
     * @return array{mime: string, extension: string}|null
     */
    public function detectAllowedFormat(string $realPath): ?array
    {
        if (! is_file($realPath) || ! is_readable($realPath)) {
            return null;
        }

        $imageInfo = @getimagesize($realPath);
        if (is_array($imageInfo) && isset($imageInfo['mime'])) {
            $mime = strtolower((string) $imageInfo['mime']);
            if (isset(self::MIME_TO_EXTENSION[$mime])) {
                return [
                    'mime' => $mime === 'image/jpg' || $mime === 'image/pjpeg' ? 'image/jpeg' : $mime,
                    'extension' => self::MIME_TO_EXTENSION[$mime],
                ];
            }
        }

        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detectedMime = strtolower((string) @finfo_file($finfo, $realPath));
                @finfo_close($finfo);

                if (isset(self::MIME_TO_EXTENSION[$detectedMime])) {
                    return [
                        'mime' => $detectedMime,
                        'extension' => self::MIME_TO_EXTENSION[$detectedMime],
                    ];
                }
            }
        }

        return $this->detectHeicMagicBytes($realPath);
    }

    /**
     * Store validated selfie photo on private local disk with safe iOS/iPhone fallback handling.
     *
     * @throws ValidationException
     */
    public function store(UploadedFile $photo, ?CarbonInterface $timestamp = null): string
    {
        $realPath = $photo->getRealPath();

        if ($realPath === false || ! is_readable($realPath)) {
            throw ValidationException::withMessages([
                'photo' => 'Berkas foto selfie tidak dapat dibaca. Ambil foto ulang.',
            ]);
        }

        $detected = $this->detectAllowedFormat($realPath);

        if ($detected === null) {
            throw ValidationException::withMessages([
                'photo' => 'Format foto tidak didukung. Gunakan foto kamera berformat WebP, JPEG, PNG, atau HEIC/HEIF.',
            ]);
        }

        $moment = $timestamp ?? now();
        $directory = sprintf('absensi/%s/%s', $moment->format('Y'), $moment->format('m'));
        $uuid = Str::uuid()->toString();

        // Convert PNG/HEIC to JPEG when supported; keep the validated original otherwise.
        if ($detected['mime'] === 'image/png') {
            $convertedJpeg = $this->tryConvertPngToJpeg($realPath);
            if ($convertedJpeg !== null) {
                return $this->putRawBytes("{$directory}/{$uuid}.jpg", $convertedJpeg);
            }
        }

        if (in_array($detected['extension'], ['heic', 'heif'], true)) {
            $convertedJpeg = $this->tryConvertHeicToJpegWithImagick($realPath);
            if ($convertedJpeg !== null) {
                return $this->putRawBytes("{$directory}/{$uuid}.jpg", $convertedJpeg);
            }
        }

        $filename = "{$uuid}.{$detected['extension']}";

        // Store on private local disk; served only via authenticated MediaController.
        $storedPath = Storage::disk('local')->putFileAs($directory, $photo, $filename);

        if ($storedPath === false) {
            throw ValidationException::withMessages([
                'photo' => 'Gagal menyimpan foto absensi. Coba kembali.',
            ]);
        }

        return $storedPath;
    }

    /**
     * Backward-compatible alias for callers expecting storeWebp().
     *
     * @throws ValidationException
     */
    public function storeWebp(UploadedFile $photo, ?CarbonInterface $timestamp = null): string
    {
        return $this->store($photo, $timestamp);
    }

    public function deleteQuietly(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk('local')->delete($path);
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Prepare a Telegram sendPhoto-compatible image payload (JPEG/PNG) from local storage.
     *
     * @return array{bytes: string, filename: string, mime: string}|null
     */
    public function prepareTelegramPhoto(?string $relativePath, string $basenamePrefix = 'selfie'): ?array
    {
        $fullPath = $this->resolveStoredFullPath($relativePath);

        if ($fullPath === null) {
            return null;
        }

        $detected = $this->detectAllowedFormat($fullPath);

        if ($detected === null) {
            return null;
        }

        if ($detected['mime'] === 'image/jpeg') {
            $bytes = @file_get_contents($fullPath);

            return (is_string($bytes) && $bytes !== '')
                ? ['bytes' => $bytes, 'filename' => "{$basenamePrefix}.jpg", 'mime' => 'image/jpeg']
                : null;
        }

        if ($detected['mime'] === 'image/png') {
            $bytes = @file_get_contents($fullPath);

            return (is_string($bytes) && $bytes !== '')
                ? ['bytes' => $bytes, 'filename' => "{$basenamePrefix}.png", 'mime' => 'image/png']
                : null;
        }

        if ($detected['mime'] === 'image/webp') {
            $jpegBytes = $this->tryConvertWebpToJpeg($fullPath);

            return $jpegBytes !== null
                ? ['bytes' => $jpegBytes, 'filename' => "{$basenamePrefix}.jpg", 'mime' => 'image/jpeg']
                : null;
        }

        if (in_array($detected['extension'], ['heic', 'heif'], true)) {
            $jpegBytes = $this->tryConvertHeicToJpegWithImagick($fullPath);

            return $jpegBytes !== null
                ? ['bytes' => $jpegBytes, 'filename' => "{$basenamePrefix}.jpg", 'mime' => 'image/jpeg']
                : null;
        }

        return null;
    }

    private function resolveStoredFullPath(?string $relativePath): ?string
    {
        if ($relativePath === null || trim($relativePath) === '') {
            return null;
        }

        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($relativePath)) {
                $fullPath = Storage::disk($disk)->path($relativePath);

                if (is_file($fullPath) && is_readable($fullPath)) {
                    return $fullPath;
                }
            }
        }

        return null;
    }

    private function tryConvertWebpToJpeg(string $realPath): ?string
    {
        if (function_exists('imagecreatefromwebp') && function_exists('imagejpeg')) {
            try {
                $source = @imagecreatefromwebp($realPath);
                if ($source !== false) {
                    $width = imagesx($source);
                    $height = imagesy($source);
                    $canvas = imagecreatetruecolor($width, $height);

                    if ($canvas !== false) {
                        $white = imagecolorallocate($canvas, 255, 255, 255);
                        imagefill($canvas, 0, 0, $white);
                        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);

                        ob_start();
                        $ok = imagejpeg($canvas, null, 85);
                        $bytes = ob_get_clean();

                        imagedestroy($source);
                        imagedestroy($canvas);

                        if ($ok && is_string($bytes) && $bytes !== '') {
                            return $bytes;
                        }
                    } else {
                        imagedestroy($source);
                    }
                }
            } catch (Throwable $exception) {
                Log::warning('Konversi WebP ke JPEG via GD untuk Telegram gagal.', [
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if (extension_loaded('imagick') && class_exists(\Imagick::class)) {
            try {
                $imagick = new \Imagick($realPath);
                $imagick->setImageFormat('jpeg');
                $imagick->setImageCompressionQuality(85);
                $bytes = $imagick->getImageBlob();
                $imagick->clear();
                $imagick->destroy();

                if ($bytes !== '') {
                    return $bytes;
                }
            } catch (Throwable $exception) {
                Log::warning('Konversi WebP ke JPEG via Imagick untuk Telegram gagal.', [
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return null;
    }

    /**
     * @return array{mime: string, extension: string}|null
     */
    private function detectHeicMagicBytes(string $realPath): ?array
    {
        $handle = @fopen($realPath, 'rb');
        if ($handle === false) {
            return null;
        }

        $header = @fread($handle, 32);
        @fclose($handle);

        if (! is_string($header) || strlen($header) < 12) {
            return null;
        }

        if (substr($header, 4, 4) !== 'ftyp') {
            return null;
        }

        $majorBrand = strtolower(substr($header, 8, 4));
        if (! in_array($majorBrand, self::HEIC_FTYP_BRANDS, true)) {
            return null;
        }

        $isHeif = in_array($majorBrand, ['mif1', 'msf1'], true);

        return [
            'mime' => $isHeif ? 'image/heif' : 'image/heic',
            'extension' => $isHeif ? 'heif' : 'heic',
        ];
    }

    private function tryConvertPngToJpeg(string $realPath): ?string
    {
        if (! function_exists('imagecreatefrompng') || ! function_exists('imagejpeg')) {
            return null;
        }

        try {
            $source = @imagecreatefrompng($realPath);
            if ($source === false) {
                return null;
            }

            $width = imagesx($source);
            $height = imagesy($source);
            $canvas = imagecreatetruecolor($width, $height);
            if ($canvas === false) {
                imagedestroy($source);

                return null;
            }

            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);
            imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);

            ob_start();
            $ok = imagejpeg($canvas, null, 82);
            $bytes = ob_get_clean();

            imagedestroy($source);
            imagedestroy($canvas);

            return ($ok && is_string($bytes) && $bytes !== '') ? $bytes : null;
        } catch (Throwable $exception) {
            Log::warning('Konversi PNG ke JPEG gagal, menggunakan berkas PNG asli.', [
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function tryConvertHeicToJpegWithImagick(string $realPath): ?string
    {
        if (! extension_loaded('imagick') || ! class_exists(\Imagick::class)) {
            return null;
        }

        try {
            $imagick = new \Imagick($realPath);
            $imagick->setImageFormat('jpeg');
            $imagick->setImageCompressionQuality(82);
            $bytes = $imagick->getImageBlob();
            $imagick->clear();
            $imagick->destroy();

            return ($bytes !== '') ? $bytes : null;
        } catch (Throwable $exception) {
            Log::warning('Konversi HEIC/HEIF ke JPEG gagal, menggunakan berkas asli.', [
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @throws ValidationException
     */
    private function putRawBytes(string $path, string $bytes): string
    {
        $saved = Storage::disk('local')->put($path, $bytes);

        if (! $saved) {
            throw ValidationException::withMessages([
                'photo' => 'Gagal menyimpan foto absensi. Coba kembali.',
            ]);
        }

        return $path;
    }
}
