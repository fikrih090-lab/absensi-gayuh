<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function attendancePhoto(Request $request, Attendance $attendance, string $type): StreamedResponse
    {
        $user = $request->user();

        if ($user === null || (! $user->isManagement() && $attendance->user_id !== $user->id)) {
            abort(403, 'Anda tidak memiliki izin mengakses foto absensi ini.');
        }

        if ($type === 'out') {
            $attendance->loadMissing('checkout');
        }

        $path = match ($type) {
            'in' => $attendance->photo_in_path,
            'out' => $attendance->resolvedPhotoOutPath(),
            'midnight_1' => $attendance->midnight_check_1_photo_path,
            'midnight_2' => $attendance->midnight_check_2_photo_path,
            default => null,
        };

        return $this->streamPrivateOrLegacyPublic($path);
    }

    public function leaveAttachment(Request $request, LeaveRequest $leaveRequest): StreamedResponse
    {
        $user = $request->user();

        if ($user === null || (! $user->isManagement() && $leaveRequest->user_id !== $user->id)) {
            abort(403, 'Anda tidak memiliki izin mengakses lampiran ini.');
        }

        return $this->streamPrivateOrLegacyPublic($leaveRequest->attachment_path);
    }

    public function overtimeAttachment(Request $request, OvertimeRequest $overtimeRequest): StreamedResponse
    {
        $user = $request->user();

        if ($user === null || (! $user->isManagement() && $overtimeRequest->user_id !== $user->id)) {
            abort(403, 'Anda tidak memiliki izin mengakses lampiran lembur ini.');
        }

        return $this->streamPrivateOrLegacyPublic($overtimeRequest->attachment_path);
    }

    private function streamPrivateOrLegacyPublic(?string $path): StreamedResponse
    {
        if ($path === null || $path === '') {
            abort(404);
        }

        // Prefer private local disk; fall back to public disk for legacy seeded files.
        $disk = Storage::disk('local')->exists($path)
            ? 'local'
            : (Storage::disk('public')->exists($path) ? 'public' : null);

        if ($disk === null) {
            abort(404);
        }

        $headers = [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $explicitContentType = match ($extension) {
            'webp' => 'image/webp',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'heic' => 'image/heic',
            'heif' => 'image/heif',
            default => null,
        };

        if ($explicitContentType !== null) {
            $headers['Content-Type'] = $explicitContentType;
        }

        return Storage::disk($disk)->response($path, null, $headers);
    }
}
