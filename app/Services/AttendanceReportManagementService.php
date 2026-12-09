<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceCheckout;
use App\Models\AttendanceClockInLog;
use App\Models\AttendancePenalty;
use App\Models\LeaveBalance;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AttendanceReportManagementService
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly AttendancePhotoService $photoService,
        private readonly PenaltyService $penaltyService,
        private readonly AdminBadgeService $badgeService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function createRecord(User $actor, array $data): Attendance
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $employee = User::query()->findOrFail((int) $data['user_id']);
        $shift = Shift::query()->findOrFail((int) $data['shift_id']);
        $workDate = CarbonImmutable::parse((string) $data['work_date'], $timezone)->toDateString();

        if (Attendance::query()->where('user_id', $employee->id)->forDate($workDate)->exists()) {
            throw ValidationException::withMessages([
                'work_date' => 'Data absensi untuk karyawan dan tanggal kerja tersebut sudah ada. Gunakan tombol Edit untuk mengubahnya.',
            ]);
        }

        $officeId = $this->resolveOfficeId($employee, $data['office_id'] ?? null);
        $status = AttendanceStatus::from((string) $data['status']);
        $clockInAt = $this->parseClockInTimestamp($workDate, $data['clock_in_time'] ?? null, $timezone);
        $checkedOutAt = $this->parseClockOutTimestamp($workDate, $data['clock_out_time'] ?? null, $clockInAt, $shift, $timezone);
        $lateMinutes = $this->resolveLateMinutes($status, $shift, $workDate, $clockInAt, $data['late_minutes'] ?? null);
        $cleanNotes = $this->normalizeNotes($data['notes'] ?? null);

        $attendance = DB::transaction(function () use (
            $employee,
            $officeId,
            $shift,
            $workDate,
            $clockInAt,
            $checkedOutAt,
            $status,
            $lateMinutes,
            $cleanNotes
        ): Attendance {
            $created = Attendance::query()->create([
                'user_id' => $employee->id,
                'office_id' => $officeId,
                'shift_id' => $shift->id,
                'work_date' => $workDate,
                'clock_in_at' => $clockInAt,
                'clock_in_count' => $clockInAt !== null ? 1 : 0,
                'clock_out_at' => null,
                'photo_out_path' => null,
                'is_missing_clock_out' => false,
                'late_minutes' => $lateMinutes,
                'status' => $status,
                'notes' => $cleanNotes,
            ]);

            if ($checkedOutAt !== null) {
                AttendanceCheckout::query()->create([
                    'user_id' => $employee->id,
                    'attendance_id' => $created->id,
                    'shift_id' => $shift->id,
                    'office_id' => $officeId,
                    'work_date' => $workDate,
                    'checked_out_at' => $checkedOutAt,
                    'is_late' => false,
                    'late_minutes' => 0,
                    'notes' => $cleanNotes ?? 'Input manual oleh Admin/HRD.',
                ]);
            }

            return $created->fresh(['user', 'office', 'shift', 'checkout.office']);
        });

        $this->badgeService->forget();

        Log::info('attendance_report.record_created', [
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'actor_role' => $actor->role?->value,
            'attendance_id' => $attendance->id,
            'target_user_id' => $employee->id,
            'work_date' => $workDate,
            'has_checkout' => $checkedOutAt !== null,
        ]);

        return $attendance;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRecord(User $actor, Attendance $attendance, array $data): Attendance
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $shift = Shift::query()->findOrFail((int) $data['shift_id']);
        $employee = $attendance->user()->firstOrFail();
        $workDate = $attendance->work_date->toDateString();

        $officeId = $this->resolveOfficeId($employee, $data['office_id'] ?? $attendance->office_id);
        $status = AttendanceStatus::from((string) $data['status']);
        $clockInAt = $this->parseClockInTimestamp($workDate, $data['clock_in_time'] ?? null, $timezone);
        $checkedOutAt = $this->parseClockOutTimestamp($workDate, $data['clock_out_time'] ?? null, $clockInAt, $shift, $timezone);
        $lateMinutes = $this->resolveLateMinutes($status, $shift, $workDate, $clockInAt, $data['late_minutes'] ?? null);
        $cleanNotes = $this->normalizeNotes($data['notes'] ?? null);

        $updated = DB::transaction(function () use (
            $attendance,
            $officeId,
            $shift,
            $workDate,
            $clockInAt,
            $checkedOutAt,
            $status,
            $lateMinutes,
            $cleanNotes
        ): Attendance {
            $locked = Attendance::query()
                ->with('checkout')
                ->whereKey($attendance->id)
                ->lockForUpdate()
                ->firstOrFail();

            $wasMissingClockOut = (bool) $locked->is_missing_clock_out;

            $locked->update([
                'office_id' => $officeId,
                'shift_id' => $shift->id,
                'clock_in_at' => $clockInAt,
                'clock_in_count' => $clockInAt !== null ? max(1, (int) $locked->clock_in_count) : 0,
                'clock_out_at' => null,
                'photo_out_path' => null,
                'clock_out_office_id' => null,
                'lat_out' => null,
                'lng_out' => null,
                'distance_out_meters' => null,
                'is_missing_clock_out' => $checkedOutAt !== null ? false : $locked->is_missing_clock_out,
                'late_minutes' => $lateMinutes,
                'status' => $status,
                'notes' => $cleanNotes,
            ]);

            if ($checkedOutAt !== null) {
                $existingCheckout = $locked->checkout;

                AttendanceCheckout::query()->updateOrCreate(
                    ['attendance_id' => $locked->id],
                    [
                        'user_id' => $locked->user_id,
                        'shift_id' => $shift->id,
                        'office_id' => $existingCheckout?->office_id ?? $officeId,
                        'work_date' => $workDate,
                        'checked_out_at' => $checkedOutAt,
                        'lat_out' => $existingCheckout?->lat_out,
                        'lng_out' => $existingCheckout?->lng_out,
                        'accuracy_out' => $existingCheckout?->accuracy_out,
                        'distance_out_meters' => $existingCheckout?->distance_out_meters,
                        'photo_out_path' => $existingCheckout?->photo_out_path,
                        'is_late' => false,
                        'late_minutes' => 0,
                        'notes' => $cleanNotes ?? ($existingCheckout?->notes ?? 'Diperbarui oleh Admin/HRD.'),
                    ]
                );

                if ($wasMissingClockOut) {
                    $this->penaltyService->clearMissingClockOutPenalty($locked);
                }
            } else {
                $locked->checkout()?->delete();
            }

            return $locked->fresh(['user', 'office', 'shift', 'checkout.office']);
        });

        $this->badgeService->forget();

        Log::info('attendance_report.record_updated', [
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'actor_role' => $actor->role?->value,
            'attendance_id' => $updated->id,
            'target_user_id' => $updated->user_id,
            'work_date' => $workDate,
            'has_checkout' => $checkedOutAt !== null,
        ]);

        return $updated;
    }

    public function deleteRecord(User $actor, Attendance $attendance): void
    {
        $photoPaths = [];
        $meta = [
            'attendance_id' => $attendance->id,
            'target_user_id' => $attendance->user_id,
            'work_date' => $attendance->work_date->toDateString(),
        ];

        DB::transaction(function () use ($attendance, &$photoPaths): void {
            $locked = Attendance::query()
                ->with(['checkout', 'penalties', 'clockInLogs'])
                ->whereKey($attendance->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return;
            }

            $photoPaths = $this->collectPhotoPaths(collect([$locked]));
            $this->restoreLeaveBalancesForPenalties($locked->penalties);

            AttendancePenalty::query()->where('attendance_id', $locked->id)->delete();
            AttendanceClockInLog::query()->where('attendance_id', $locked->id)->delete();
            AttendanceCheckout::query()->where('attendance_id', $locked->id)->delete();
            $locked->delete();
        });

        foreach ($photoPaths as $path) {
            $this->photoService->deleteQuietly($path);
        }

        $this->badgeService->forget();

        Log::warning('attendance_report.record_deleted', array_merge($meta, [
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'actor_role' => $actor->role?->value,
        ]));
    }

    private const int CLEAR_CHUNK_SIZE = 500;

    /**
     * Permanently clear attendance report records in memory-safe batches.
     *
     * @param  array{
     *     start_date?: ?string,
     *     end_date?: ?string,
     *     division?: ?string,
     *     user_id?: ?int,
     *     only_missing_clock_out?: bool
     * }  $filters
     * @return array{attendances: int, checkouts: int, penalties: int, clock_in_logs: int}
     */
    public function clearRecords(User $actor, string $scope, array $filters = []): array
    {
        $photoPathSet = [];

        $counts = DB::transaction(function () use ($scope, $filters, &$photoPathSet): array {
            $deletedAttendances = 0;
            $deletedCheckouts = 0;
            $deletedPenalties = 0;
            $deletedLogs = 0;
            $lastId = 0;

            while (true) {
                $batchQuery = Attendance::query()
                    ->with(['checkout', 'penalties', 'clockInLogs'])
                    ->where('id', '>', $lastId)
                    ->orderBy('id')
                    ->limit(self::CLEAR_CHUNK_SIZE);

                if ($scope === 'filtered') {
                    if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
                        $batchQuery->betweenDates((string) $filters['start_date'], (string) $filters['end_date']);
                    }

                    if (! empty($filters['user_id'])) {
                        $batchQuery->where('user_id', (int) $filters['user_id']);
                    } elseif (! empty($filters['division'])) {
                        $division = (string) $filters['division'];
                        $batchQuery->whereHas('user', fn (Builder $q): Builder => $q->where('division', $division));
                    }

                    if (! empty($filters['only_missing_clock_out'])) {
                        $batchQuery->missingClockOut();
                    }
                }

                $batch = $batchQuery->lockForUpdate()->get();

                if ($batch->isEmpty()) {
                    break;
                }

                $lastId = (int) $batch->last()->id;
                $batchIds = $batch->pluck('id')->all();

                foreach ($this->collectPhotoPaths($batch) as $path) {
                    $photoPathSet[$path] = true;
                }

                $batchPenalties = AttendancePenalty::query()
                    ->whereIn('attendance_id', $batchIds)
                    ->lockForUpdate()
                    ->get();

                $this->restoreLeaveBalancesForPenalties($batchPenalties);

                $deletedPenalties += (int) AttendancePenalty::query()->whereIn('attendance_id', $batchIds)->delete();
                $deletedLogs += (int) AttendanceClockInLog::query()->whereIn('attendance_id', $batchIds)->delete();
                $deletedCheckouts += (int) AttendanceCheckout::query()->whereIn('attendance_id', $batchIds)->delete();
                $deletedAttendances += (int) Attendance::query()->whereIn('id', $batchIds)->delete();
            }

            // Wipe any standalone/orphan records remaining when clearing all report data.
            if ($scope === 'all') {
                $lastPenaltyId = 0;
                while (true) {
                    $orphanPenalties = AttendancePenalty::query()
                        ->where('id', '>', $lastPenaltyId)
                        ->orderBy('id')
                        ->limit(self::CLEAR_CHUNK_SIZE)
                        ->lockForUpdate()
                        ->get();

                    if ($orphanPenalties->isEmpty()) {
                        break;
                    }

                    $lastPenaltyId = (int) $orphanPenalties->last()->id;
                    $this->restoreLeaveBalancesForPenalties($orphanPenalties);
                    $deletedPenalties += (int) AttendancePenalty::query()
                        ->whereIn('id', $orphanPenalties->pluck('id')->all())
                        ->delete();
                }

                $deletedLogs += (int) AttendanceClockInLog::query()->delete();
                $deletedCheckouts += (int) AttendanceCheckout::query()->delete();
            }

            return [
                'attendances' => $deletedAttendances,
                'checkouts' => $deletedCheckouts,
                'penalties' => $deletedPenalties,
                'clock_in_logs' => $deletedLogs,
            ];
        });

        foreach (array_keys($photoPathSet) as $path) {
            $this->photoService->deleteQuietly($path);
        }

        $this->badgeService->forget();

        Log::warning('attendance_report.cleared', [
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'actor_role' => $actor->role?->value,
            'scope' => $scope,
            'filters' => $filters,
            'deleted_attendances' => $counts['attendances'],
            'deleted_checkouts' => $counts['checkouts'],
            'deleted_penalties' => $counts['penalties'],
            'deleted_clock_in_logs' => $counts['clock_in_logs'],
            'executed_at' => now(config('app.timezone', 'Asia/Jakarta'))->toIso8601String(),
        ]);

        return $counts;
    }

    /**
     * @param  Collection<int, AttendancePenalty>  $penalties
     */
    private function restoreLeaveBalancesForPenalties(Collection $penalties): void
    {
        foreach ($penalties as $penalty) {
            if ($penalty->is_waived || ! $penalty->is_leave_deducted || (int) $penalty->leave_deduction_days <= 0) {
                continue;
            }

            $year = (int) $penalty->penalty_date->year;
            $lockedBalance = LeaveBalance::query()
                ->where('user_id', $penalty->user_id)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if ($lockedBalance !== null) {
                $restoredUsed = max(0, (int) $lockedBalance->used_days - (int) $penalty->leave_deduction_days);
                $lockedBalance->update([
                    'used_days' => $restoredUsed,
                    'remaining_days' => max(0, (int) $lockedBalance->total_quota - $restoredUsed),
                ]);
            }
        }
    }

    /**
     * @param  Collection<int, Attendance>  $attendances
     * @return list<string>
     */
    private function collectPhotoPaths(Collection $attendances): array
    {
        $paths = [];

        foreach ($attendances as $att) {
            foreach ([
                $att->photo_in_path,
                $att->getRawOriginal('photo_out_path'),
                $att->checkout?->photo_out_path,
                $att->midnight_check_1_photo_path,
                $att->midnight_check_2_photo_path,
            ] as $candidate) {
                if (is_string($candidate) && $candidate !== '') {
                    $paths[] = $candidate;
                }
            }

            foreach ($att->clockInLogs as $log) {
                if (is_string($log->photo_in_path) && $log->photo_in_path !== '') {
                    $paths[] = $log->photo_in_path;
                }
            }
        }

        return array_values(array_unique($paths));
    }

    private function resolveOfficeId(User $employee, mixed $requestedOfficeId): int
    {
        if ($requestedOfficeId !== null && $requestedOfficeId !== '') {
            return (int) $requestedOfficeId;
        }

        if ($employee->default_office_id !== null) {
            return (int) $employee->default_office_id;
        }

        $fallback = OfficeLocation::query()->active()->orderBy('id')->first()
            ?? OfficeLocation::query()->orderBy('id')->first();

        if ($fallback === null) {
            throw ValidationException::withMessages([
                'office_id' => 'Belum ada master lokasi kantor yang tersedia.',
            ]);
        }

        return (int) $fallback->id;
    }

    private function parseClockInTimestamp(string $workDate, mixed $time, string $timezone): ?CarbonImmutable
    {
        $clean = trim((string) ($time ?? ''));
        if ($clean === '') {
            return null;
        }

        return CarbonImmutable::parse("{$workDate} {$clean}:00", $timezone);
    }

    private function parseClockOutTimestamp(
        string $workDate,
        mixed $time,
        ?CarbonImmutable $clockInAt,
        Shift $shift,
        string $timezone
    ): ?CarbonImmutable {
        $clean = trim((string) ($time ?? ''));
        if ($clean === '') {
            return null;
        }

        $candidate = CarbonImmutable::parse("{$workDate} {$clean}:00", $timezone);

        if ($clockInAt !== null && $candidate->lessThanOrEqualTo($clockInAt)) {
            $candidate = $candidate->addDay();
        } elseif ($clockInAt === null && $shift->isOvernightShift() && $candidate->hour < 12) {
            $candidate = $candidate->addDay();
        }

        return $candidate;
    }

    private function resolveLateMinutes(
        AttendanceStatus $status,
        Shift $shift,
        string $workDate,
        ?CarbonImmutable $clockInAt,
        mixed $requestedLateMinutes
    ): int {
        if ($status !== AttendanceStatus::Late) {
            return 0;
        }

        if ($requestedLateMinutes !== null && $requestedLateMinutes !== '') {
            return max(0, (int) $requestedLateMinutes);
        }

        if ($clockInAt === null) {
            return 0;
        }

        return $this->attendanceService->calculateLateMinutes($shift, $workDate, $clockInAt);
    }

    private function normalizeNotes(mixed $notes): ?string
    {
        $clean = trim((string) ($notes ?? ''));

        return $clean !== '' ? $clean : null;
    }
}
