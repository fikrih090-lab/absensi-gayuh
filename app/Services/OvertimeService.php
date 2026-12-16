<?php

namespace App\Services;

use App\Enums\OvertimeStatus;
use App\Models\Attendance;
use App\Models\OvertimeRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class OvertimeService
{
    public const int MIN_OVERTIME_MINUTES = 15;

    public const int MAX_OVERTIME_MINUTES = 960;

    public const int AUTO_DETECT_THRESHOLD_MINUTES = 30;

    /**
     * @return array{minutes: int, is_cross_day: bool}
     *
     * @throws ValidationException
     */
    public function calculateDuration(string $startTime, string $endTime): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $start = CarbonImmutable::parse('2026-01-01 '.substr(trim($startTime), 0, 5).':00', $tz);
        $end = CarbonImmutable::parse('2026-01-01 '.substr(trim($endTime), 0, 5).':00', $tz);

        $isCrossDay = false;
        if ($end->lessThanOrEqualTo($start)) {
            $end = $end->addDay();
            $isCrossDay = true;
        }

        $minutes = (int) $start->diffInMinutes($end);

        if ($minutes < self::MIN_OVERTIME_MINUTES) {
            throw ValidationException::withMessages([
                'end_time' => 'Durasi lembur minimal '.self::MIN_OVERTIME_MINUTES.' menit.',
            ]);
        }

        if ($minutes > self::MAX_OVERTIME_MINUTES) {
            throw ValidationException::withMessages([
                'end_time' => 'Durasi lembur maksimal 16 jam per pengajuan.',
            ]);
        }

        return [
            'minutes' => $minutes,
            'is_cross_day' => $isCrossDay,
        ];
    }

    /**
     * Detect recent attendances where the user clocked out >= 30 minutes past shift end and has not yet claimed overtime.
     *
     * @return Collection<int, array{
     *     attendance_id: int,
     *     overtime_date: string,
     *     date_label: string,
     *     shift_name: string,
     *     start_time: string,
     *     end_time: string,
     *     minutes: int,
     *     formatted_duration: string
     * }>
     */
    public function detectAutoCandidatesForUser(User $user, int $limit = 5): Collection
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $since = CarbonImmutable::now($tz)->subDays(14)->toDateString();

        $claimedDates = $user->overtimeRequests()
            ->whereIn('status', [OvertimeStatus::Pending, OvertimeStatus::Approved])
            ->where('overtime_date', '>=', $since)
            ->pluck('overtime_date')
            ->map(fn ($date): string => $date->toDateString())
            ->all();

        $attendances = $user->attendances()
            ->with(['shift:id,name,start_time,end_time,is_overnight', 'checkout'])
            ->where('work_date', '>=', $since)
            ->whereNotNull('clock_in_at')
            ->latest('work_date')
            ->limit(20)
            ->get();

        $candidates = collect();

        foreach ($attendances as $att) {
            $workDateStr = $att->work_date->toDateString();
            if (in_array($workDateStr, $claimedDates, true)) {
                continue;
            }

            $clockOutAt = $att->resolvedClockOutAt();
            if ($clockOutAt === null || $att->shift === null) {
                continue;
            }

            $shiftEnd = $att->shift->windowBoundsForAttendance($workDateStr, $att->clock_in_at, $tz)['end'];
            $clockOutWib = CarbonImmutable::instance($clockOutAt)->setTimezone($tz);

            if ($clockOutWib->lessThanOrEqualTo($shiftEnd)) {
                continue;
            }

            $extraMinutes = (int) $shiftEnd->diffInMinutes($clockOutWib);
            if ($extraMinutes < self::AUTO_DETECT_THRESHOLD_MINUTES || $extraMinutes > self::MAX_OVERTIME_MINUTES) {
                continue;
            }

            $hours = intdiv($extraMinutes, 60);
            $mins = $extraMinutes % 60;
            $formatted = $hours > 0 && $mins > 0 ? "{$hours}j {$mins}m" : ($hours > 0 ? "{$hours} jam" : "{$mins} mnt");

            $candidates->push([
                'attendance_id' => $att->id,
                'overtime_date' => $workDateStr,
                'date_label' => $att->work_date->translatedFormat('D, d M Y'),
                'shift_name' => $att->shift->name,
                'start_time' => $shiftEnd->format('H:i'),
                'end_time' => $clockOutWib->format('H:i'),
                'minutes' => $extraMinutes,
                'formatted_duration' => $formatted,
            ]);

            if ($candidates->count() >= $limit) {
                break;
            }
        }

        return $candidates;
    }

    /**
     * Submit an overtime request (open to any active user role).
     *
     * @param  array{overtime_date: string, start_time: string, end_time: string, reason: string}  $data
     *
     * @throws ValidationException
     */
    public function submit(User $user, array $data, ?UploadedFile $attachment = null): OvertimeRequest
    {
        $overtimeDate = CarbonImmutable::parse((string) $data['overtime_date'])->toDateString();
        $startTime = substr(trim((string) $data['start_time']), 0, 5);
        $endTime = substr(trim((string) $data['end_time']), 0, 5);

        $duration = $this->calculateDuration($startTime, $endTime);

        $hasDuplicate = $user->overtimeRequests()
            ->whereDate('overtime_date', $overtimeDate)
            ->whereIn('status', [OvertimeStatus::Pending, OvertimeStatus::Approved])
            ->exists();

        if ($hasDuplicate) {
            throw ValidationException::withMessages([
                'overtime_date' => 'Anda sudah memiliki pengajuan lembur aktif pada tanggal tersebut.',
            ]);
        }

        $linkedAttendance = Attendance::query()
            ->where('user_id', $user->id)
            ->forDate($overtimeDate)
            ->first(['id']);

        $attachmentPath = $this->storeAttachment($attachment);

        try {
            $overtime = OvertimeRequest::query()->create([
                'user_id' => $user->id,
                'attendance_id' => $linkedAttendance?->id,
                'overtime_date' => $overtimeDate,
                'start_time' => "{$startTime}:00",
                'end_time' => "{$endTime}:00",
                'is_cross_day' => $duration['is_cross_day'],
                'requested_minutes' => $duration['minutes'],
                'approved_minutes' => null,
                'reason' => trim((string) $data['reason']),
                'attachment_path' => $attachmentPath,
                'status' => OvertimeStatus::Pending,
            ]);

            $this->flushCaches();

            return $overtime;
        } catch (Throwable $exception) {
            if ($attachmentPath !== null) {
                Storage::disk('local')->delete($attachmentPath);
            }

            throw $exception;
        }
    }

    /**
     * Direct approved overtime recording (SPL) by Admin or HRD.
     *
     * @param  array{overtime_date: string, start_time: string, end_time: string, reason: string, review_notes?: ?string}  $data
     *
     * @throws ValidationException
     */
    public function createDirect(User $actor, User $target, array $data, ?UploadedFile $attachment = null): OvertimeRequest
    {
        $overtimeDate = CarbonImmutable::parse((string) $data['overtime_date'])->toDateString();
        $startTime = substr(trim((string) $data['start_time']), 0, 5);
        $endTime = substr(trim((string) $data['end_time']), 0, 5);

        $duration = $this->calculateDuration($startTime, $endTime);

        $hasDuplicate = $target->overtimeRequests()
            ->whereDate('overtime_date', $overtimeDate)
            ->whereIn('status', [OvertimeStatus::Pending, OvertimeStatus::Approved])
            ->exists();

        if ($hasDuplicate) {
            throw ValidationException::withMessages([
                'overtime_date' => "Karyawan {$target->name} sudah memiliki catatan lembur aktif pada tanggal tersebut.",
            ]);
        }

        $linkedAttendance = Attendance::query()
            ->where('user_id', $target->id)
            ->forDate($overtimeDate)
            ->first(['id']);

        $attachmentPath = $this->storeAttachment($attachment);

        try {
            $overtime = OvertimeRequest::query()->create([
                'user_id' => $target->id,
                'attendance_id' => $linkedAttendance?->id,
                'overtime_date' => $overtimeDate,
                'start_time' => "{$startTime}:00",
                'end_time' => "{$endTime}:00",
                'is_cross_day' => $duration['is_cross_day'],
                'requested_minutes' => $duration['minutes'],
                'approved_minutes' => $duration['minutes'],
                'reason' => trim((string) $data['reason']),
                'attachment_path' => $attachmentPath,
                'status' => OvertimeStatus::Approved,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'review_notes' => trim((string) ($data['review_notes'] ?? '')) ?: 'Dicatat langsung oleh manajemen (SPL).',
            ]);

            $this->flushCaches();

            return $overtime;
        } catch (Throwable $exception) {
            if ($attachmentPath !== null) {
                Storage::disk('local')->delete($attachmentPath);
            }

            throw $exception;
        }
    }

    /**
     * @throws ValidationException
     */
    public function approve(
        OvertimeRequest $overtime,
        User $approver,
        ?int $approvedMinutes = null,
        ?string $reviewNotes = null
    ): OvertimeRequest {
        $result = DB::transaction(function () use ($overtime, $approver, $approvedMinutes, $reviewNotes): OvertimeRequest {
            $locked = OvertimeRequest::query()->whereKey($overtime->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OvertimeStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => 'Pengajuan lembur ini sudah diproses sebelumnya.',
                ]);
            }

            $finalMinutes = $approvedMinutes !== null
                ? max(self::MIN_OVERTIME_MINUTES, min(self::MAX_OVERTIME_MINUTES, $approvedMinutes))
                : $locked->requested_minutes;

            $cleanNotes = trim((string) ($reviewNotes ?? ''));

            $locked->update([
                'status' => OvertimeStatus::Approved,
                'approved_minutes' => $finalMinutes,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'review_notes' => $cleanNotes !== '' ? $cleanNotes : null,
            ]);

            return $locked->fresh(['user', 'approver']);
        });

        $this->flushCaches();

        return $result;
    }

    /**
     * @throws ValidationException
     */
    public function reject(OvertimeRequest $overtime, User $approver, ?string $reviewNotes = null): OvertimeRequest
    {
        $result = DB::transaction(function () use ($overtime, $approver, $reviewNotes): OvertimeRequest {
            $locked = OvertimeRequest::query()->whereKey($overtime->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OvertimeStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => 'Pengajuan lembur ini sudah diproses sebelumnya.',
                ]);
            }

            $cleanNotes = trim((string) ($reviewNotes ?? ''));

            $locked->update([
                'status' => OvertimeStatus::Rejected,
                'approved_minutes' => 0,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'review_notes' => $cleanNotes !== '' ? $cleanNotes : null,
            ]);

            return $locked->fresh(['user', 'approver']);
        });

        $this->flushCaches();

        return $result;
    }

    public function delete(OvertimeRequest $overtime): void
    {
        $path = $overtime->attachment_path;
        $overtime->delete();

        if (is_string($path) && $path !== '') {
            Storage::disk('local')->delete($path);
        }

        $this->flushCaches();
    }

    private function storeAttachment(?UploadedFile $attachment): ?string
    {
        if ($attachment === null) {
            return null;
        }

        $moment = now();
        $directory = sprintf('lembur/%s/%s', $moment->format('Y'), $moment->format('m'));
        $extension = strtolower($attachment->getClientOriginalExtension() ?: $attachment->extension() ?: 'bin');
        $filename = Str::uuid()->toString().'.'.$extension;
        $path = Storage::disk('local')->putFileAs($directory, $attachment, $filename);

        if ($path === false) {
            throw ValidationException::withMessages([
                'attachment' => 'Gagal menyimpan berkas lampiran lembur. Coba kembali.',
            ]);
        }

        return $path;
    }

    private function flushCaches(): void
    {
        Cache::forget(AdminBadgeService::CACHE_KEY);
        NotificationBellService::flushCache();
    }
}
