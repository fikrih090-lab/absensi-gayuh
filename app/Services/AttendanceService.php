<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceCheckout;
use App\Models\AttendanceClockInLog;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AttendanceService
{
    public const float MAX_ACCURACY_METERS = 100.0;

    public const int OVERNIGHT_WINDOW_HOURS = 18;

    public const int DYNAMIC_SHIFT_EARLY_WINDOW_MINUTES = ShiftResolutionService::DYNAMIC_SHIFT_EARLY_WINDOW_MINUTES;

    public const int MIDNIGHT_CHECK_EARLY_WINDOW_MINUTES = 60;

    public const int ANTI_FRAUD_WINDOW_MINUTES = 5;

    public const string ANTI_FRAUD_REASON = 'Indikasi titip absen (perangkat sama)';

    public const string LIVENESS_FALLBACK_REASON = 'Verifikasi keaslian wajah (liveness) tidak aktif di perangkat - perlu cek foto manual';

    /**
     * @var list<string>
     */
    private const array ALLOWED_LIVENESS_CHALLENGES = ['blink', 'mouth_open', 'turn_left', 'turn_right', 'nod_move'];

    public function __construct(
        private readonly GeofenceService $geofenceService,
        private readonly AttendancePhotoService $photoService,
        private readonly PenaltyService $penaltyService,
        private readonly TelegramNotificationService $telegramNotificationService,
        private readonly MissingClockOutService $missingClockOutService,
        private readonly ShiftResolutionService $shiftResolutionService,
        private readonly FaceRecognitionService $faceRecognitionService,
    ) {}

    /**
     * @return array{work_date: string, shift: Shift}
     *
     * @throws ValidationException
     */
    public function resolveShiftContextForClockIn(
        User $user,
        ?CarbonInterface $now = null,
        ?int $requestedShiftId = null
    ): array {
        return $this->shiftResolutionService->resolveShiftContextForClockIn($user, $now, $requestedShiftId);
    }

    /**
     * @return Collection<int, Shift>
     */
    public function resolveDynamicRotationalShifts(): Collection
    {
        return $this->shiftResolutionService->resolveDynamicRotationalShifts();
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     name: string,
     *     time_range: string,
     *     late_tolerance_minutes: int,
     *     is_overnight: bool,
     *     is_night: bool,
     *     within_window: bool,
     *     recommended: bool
     * }>
     */
    public function getDynamicShiftOptionsForMoment(
        ?CarbonInterface $now = null,
        ?int $recommendedShiftId = null
    ): array {
        return $this->shiftResolutionService->getDynamicShiftOptionsForMoment($now, $recommendedShiftId);
    }

    public function findActiveOpenSession(User $user, ?CarbonInterface $now = null): ?Attendance
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $moment = CarbonImmutable::instance($now ?? now())->setTimezone($timezone);
        $todayDate = $moment->toDateString();

        $latest = $user->attendances()
            ->with(['office', 'clockOutOffice', 'checkout.office', 'shift'])
            ->whereNotNull('clock_in_at')
            ->where(function ($sub) use ($moment, $todayDate): void {
                $sub->where('clock_in_at', '>=', $moment->subHours(self::OVERNIGHT_WINDOW_HOURS))
                    ->orWhere('work_date', $todayDate);
            })
            ->latest('clock_in_at')
            ->orderByDesc('id')
            ->first();

        if ($latest === null || $latest->hasCheckedOut()) {
            return null;
        }

        if ($latest->is_missing_clock_out && ! $this->missingClockOutService->isWithinOvertimeGraceWindow($latest, $moment, $timezone)) {
            return null;
        }

        return $latest;
    }

    /**
     * Resolve all active allowed geofence locations for the user (up to 2 assigned locations, falling back to first active office).
     *
     * @return Collection<int, OfficeLocation>
     *
     * @throws ValidationException
     */
    public function resolveAllowedOfficeLocations(User $user, ?Attendance $openAttendance = null): Collection
    {
        $offices = $user->assignedActiveOffices();

        if ($openAttendance !== null) {
            $openAttendance->loadMissing('office');
            $sessionOffice = $openAttendance->office;
            if ($sessionOffice !== null && $sessionOffice->is_active && ! $offices->contains('id', $sessionOffice->id)) {
                $offices->push($sessionOffice);
            }
        }

        if ($offices->isNotEmpty()) {
            return $offices->values();
        }

        $fallbackOffice = OfficeLocation::query()->active()->orderBy('id')->first();

        if ($fallbackOffice === null) {
            throw ValidationException::withMessages([
                'office' => 'Belum ada lokasi kantor aktif yang dikonfigurasi. Hubungi Admin.',
            ]);
        }

        return collect([$fallbackOffice]);
    }

    /**
     * @throws ValidationException
     */
    public function resolveOfficeLocation(User $user): OfficeLocation
    {
        return $this->resolveAllowedOfficeLocations($user)->first();
    }

    public function resolveMinimumClockOutAt(Attendance $attendance): ?CarbonImmutable
    {
        return $this->shiftResolutionService->resolveMinimumClockOutAt($attendance);
    }

    public function calculateLateMinutes(Shift $shift, string $workDate, CarbonInterface $clockInAt): int
    {
        return $this->shiftResolutionService->calculateLateMinutes($shift, $workDate, $clockInAt);
    }

    /**
     * @throws ValidationException
     */
    public function clockIn(
        User $user,
        float $latitude,
        float $longitude,
        float $accuracy,
        UploadedFile $photo,
        ?string $ipAddress,
        ?string $userAgent,
        ?CarbonInterface $serverNow = null,
        ?int $shiftId = null,
        bool $clientStamped = false,
        ?string $livenessStatus = null,
        ?string $livenessChallenges = null,
        ?int $livenessScore = null,
        ?string $faceDescriptor = null
    ): Attendance {
        $now = CarbonImmutable::instance($serverNow ?? now())->setTimezone(config('app.timezone', 'Asia/Jakarta'));

        if (! $user->canPerformAttendance()) {
            throw ValidationException::withMessages([
                'attendance' => 'Akun Anda tidak memiliki akses untuk melakukan absensi.',
            ]);
        }

        $this->assertAcceptableAccuracy($accuracy);
        $livenessFlag = $this->validateLivenessAndFaceMatch($user, $livenessStatus, $livenessChallenges, $livenessScore, $faceDescriptor);

        $allowedOffices = $this->resolveAllowedOfficeLocations($user);
        $geofence = $this->geofenceService->evaluateMultiple($user, $allowedOffices, $latitude, $longitude);
        $office = $geofence['office'];

        if (! $geofence['allowed']) {
            throw ValidationException::withMessages([
                'location' => $this->formatGeofenceRejectionMessage($geofence['candidates'], 'Absensi ditolak.'),
            ]);
        }

        $shiftContext = $this->resolveShiftContextForClockIn($user, $now, $shiftId);
        $workDate = $shiftContext['work_date'];
        $shift = $shiftContext['shift'];
        $lateMinutes = $this->calculateLateMinutes($shift, $workDate, $now);

        $status = ($user->is_flexible_location && ! $geofence['within_radius'])
            ? AttendanceStatus::FieldDuty
            : ($lateMinutes > 0 ? AttendanceStatus::Late : AttendanceStatus::Present);

        $normalizedIp = $ipAddress !== null ? trim($ipAddress) : null;
        $normalizedDevice = $userAgent !== null ? Str::limit(trim($userAgent), 512, '') : null;

        $storedPhotoPath = $this->photoService->store($photo, $now, $clientStamped);

        try {
            $attendance = DB::transaction(function () use (
                $user,
                $office,
                $shift,
                $workDate,
                $now,
                $latitude,
                $longitude,
                $accuracy,
                $geofence,
                $storedPhotoPath,
                $lateMinutes,
                $status,
                $normalizedDevice,
                $normalizedIp,
                $livenessFlag
            ): Attendance {
                // Serialize concurrent clock-in requests from the same employee.
                User::query()->whereKey($user->id)->lockForUpdate()->first();

                $openSession = $this->findActiveOpenSession($user, $now);

                $existingAttendance = $user->attendances()
                    ->forDate($workDate)
                    ->lockForUpdate()
                    ->first();

                if ($openSession !== null && $openSession->work_date->toDateString() !== $workDate) {
                    $canCorrectWrongShiftAcrossDate = $user->hasDynamicShiftRotation()
                        && $existingAttendance === null
                        && (int) $openSession->shift_id !== (int) $shift->id
                        && ! $openSession->hasCheckedOut()
                        && $openSession->midnight_check_1_at === null
                        && $openSession->midnight_check_2_at === null
                        && $openSession->clock_in_at !== null
                        && $openSession->clock_in_at->diffInMinutes($now, false) <= 180;

                    if ($canCorrectWrongShiftAcrossDate) {
                        $existingAttendance = Attendance::query()
                            ->whereKey($openSession->id)
                            ->lockForUpdate()
                            ->first();
                    } else {
                        throw ValidationException::withMessages([
                            'attendance' => 'Anda masih memiliki sesi absensi masuk sebelumnya yang belum pulang. Lakukan absen pulang terlebih dahulu.',
                        ]);
                    }
                }

                if (
                    $existingAttendance !== null
                    && $existingAttendance->clock_in_at === null
                    && $existingAttendance->status === AttendanceStatus::Absent
                ) {
                    throw ValidationException::withMessages([
                        'attendance' => 'Status kehadiran Anda pada tanggal ini tercatat izin atau cuti yang disetujui.',
                    ]);
                }

                $flagResult = $this->detectAndFlagSharedDevice($user, $normalizedIp, $normalizedDevice, $now);
                if ($livenessFlag['flagged']) {
                    $flagResult = [
                        'is_flagged' => true,
                        'flag_reason' => $flagResult['flag_reason']
                            ? $flagResult['flag_reason'].'; '.$livenessFlag['reason']
                            : $livenessFlag['reason'],
                    ];
                }

                if ($existingAttendance !== null) {
                    $this->archivePriorClockInAttempts($existingAttendance, $now);

                    $wasMissingClockOut = (bool) $existingAttendance->is_missing_clock_out;
                    $nextAttempt = max(
                        max(1, (int) ($existingAttendance->clock_in_count ?? 1)),
                        (int) $existingAttendance->clockInLogs()->max('attempt_number')
                    ) + 1;

                    $updatePayload = [
                        'office_id' => $office->id,
                        'clock_out_office_id' => null,
                        'shift_id' => $shift->id,
                        'work_date' => $workDate,
                        'clock_in_at' => $now,
                        'clock_in_count' => $nextAttempt,
                        'clock_out_at' => null,
                        'lat_out' => null,
                        'lng_out' => null,
                        'distance_out_meters' => null,
                        'photo_out_path' => null,
                        'is_missing_clock_out' => false,
                        'lat_in' => $latitude,
                        'lng_in' => $longitude,
                        'accuracy_in' => $accuracy,
                        'distance_in_meters' => $geofence['distance_meters'],
                        'photo_in_path' => $storedPhotoPath,
                        'late_minutes' => $lateMinutes,
                        'status' => $status,
                        'device_info' => $normalizedDevice,
                        'ip_address' => $normalizedIp,
                        'is_flagged' => $flagResult['is_flagged'],
                        'flag_reason' => $flagResult['flag_reason'],
                    ];

                    if (! $shift->isNightShift()) {
                        $updatePayload = array_merge($updatePayload, [
                            'midnight_check_1_at' => null,
                            'midnight_check_1_lat' => null,
                            'midnight_check_1_lng' => null,
                            'midnight_check_1_distance_meters' => null,
                            'midnight_check_1_office_id' => null,
                            'midnight_check_1_photo_path' => null,
                            'midnight_check_1_late_minutes' => 0,
                            'midnight_check_2_at' => null,
                            'midnight_check_2_lat' => null,
                            'midnight_check_2_lng' => null,
                            'midnight_check_2_distance_meters' => null,
                            'midnight_check_2_office_id' => null,
                            'midnight_check_2_photo_path' => null,
                            'midnight_check_2_late_minutes' => 0,
                        ]);
                    }

                    $existingAttendance->checkout()?->delete();
                    $existingAttendance->update($updatePayload);

                    $this->recordClockInLog($existingAttendance, $nextAttempt);
                    $this->penaltyService->replaceLatePenaltiesForAttendance($existingAttendance, $wasMissingClockOut);

                    return $existingAttendance->fresh(['office', 'checkout.office', 'shift']);
                }

                $created = Attendance::query()->create([
                    'user_id' => $user->id,
                    'office_id' => $office->id,
                    'shift_id' => $shift->id,
                    'work_date' => $workDate,
                    'clock_in_at' => $now,
                    'clock_in_count' => 1,
                    'lat_in' => $latitude,
                    'lng_in' => $longitude,
                    'accuracy_in' => $accuracy,
                    'distance_in_meters' => $geofence['distance_meters'],
                    'photo_in_path' => $storedPhotoPath,
                    'late_minutes' => $lateMinutes,
                    'status' => $status,
                    'device_info' => $normalizedDevice,
                    'ip_address' => $normalizedIp,
                    'is_flagged' => $flagResult['is_flagged'],
                    'flag_reason' => $flagResult['flag_reason'],
                ]);

                $this->recordClockInLog($created, 1);

                if ($created->late_minutes > 0) {
                    $this->penaltyService->recordLatePenalty($created);
                }

                return $created->load(['office', 'shift']);
            });

            if ($attendance->is_flagged || (int) $attendance->clock_in_count > 1) {
                Cache::forget('admin.nav.badges');
            }
            NotificationBellService::flushCache();

            $this->telegramNotificationService->dispatchAttendanceNotification(
                $attendance,
                'clock_in',
                max(1, (int) ($attendance->clock_in_count ?? 1))
            );

            return $attendance;
        } catch (UniqueConstraintViolationException) {
            $this->photoService->deleteQuietly($storedPhotoPath);

            throw ValidationException::withMessages([
                'attendance' => 'Absensi masuk untuk tanggal kerja ini sudah tercatat.',
            ]);
        } catch (Throwable $exception) {
            $this->photoService->deleteQuietly($storedPhotoPath);

            throw $exception;
        }
    }

    /**
     * Clock-Out requires current WIB server time to have reached the saved shift end time (supporting overnight shifts).
     *
     * @throws ValidationException
     */
    public function clockOut(
        User $user,
        float $latitude,
        float $longitude,
        float $accuracy,
        UploadedFile $photo,
        ?CarbonInterface $serverNow = null,
        bool $clientStamped = false,
        ?string $livenessStatus = null,
        ?string $livenessChallenges = null,
        ?int $livenessScore = null,
        ?string $faceDescriptor = null
    ): Attendance {
        $now = CarbonImmutable::instance($serverNow ?? now())->setTimezone(config('app.timezone', 'Asia/Jakarta'));

        if (! $user->canPerformAttendance()) {
            throw ValidationException::withMessages([
                'attendance' => 'Akun Anda tidak memiliki akses untuk melakukan absensi pulang.',
            ]);
        }

        $this->assertAcceptableAccuracy($accuracy);
        $livenessFlag = $this->validateLivenessAndFaceMatch($user, $livenessStatus, $livenessChallenges, $livenessScore, $faceDescriptor);

        $openAttendance = $this->findActiveOpenSession($user, $now);

        if ($openAttendance === null) {
            throw ValidationException::withMessages([
                'attendance' => 'Tidak ditemukan sesi absensi masuk yang masih aktif dalam '.self::OVERNIGHT_WINDOW_HOURS.' jam terakhir.',
            ]);
        }

        $this->assertMinimumClockOutTimeReached($openAttendance, $now);

        $allowedOffices = $this->resolveAllowedOfficeLocations($user, $openAttendance);
        $geofence = $this->geofenceService->evaluateMultiple($user, $allowedOffices, $latitude, $longitude);
        $clockOutOffice = $geofence['office'];

        if (! $geofence['allowed']) {
            throw ValidationException::withMessages([
                'location' => $this->formatGeofenceRejectionMessage($geofence['candidates'], 'Absen pulang ditolak.'),
            ]);
        }

        $storedPhotoPath = $this->photoService->store($photo, $now, $clientStamped);

        $recoveredMissingClockOut = false;

        try {
            $completed = DB::transaction(function () use (
                $openAttendance,
                $user,
                $clockOutOffice,
                $geofence,
                $now,
                $latitude,
                $longitude,
                $accuracy,
                $storedPhotoPath,
                $livenessFlag,
                &$recoveredMissingClockOut
            ): Attendance {
                $locked = Attendance::query()
                    ->with(['checkout', 'shift'])
                    ->whereKey($openAttendance->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->hasCheckedOut()) {
                    throw ValidationException::withMessages([
                        'attendance' => 'Sesi absensi pulang sudah tercatat sebelumnya.',
                    ]);
                }

                if ($locked->is_missing_clock_out) {
                    if (! $this->missingClockOutService->isWithinOvertimeGraceWindow($locked, $now, $now->getTimezone()->getName())) {
                        throw ValidationException::withMessages([
                            'attendance' => 'Sesi absensi sebelumnya sudah melewati batas toleransi lembur dan ditandai tidak absen pulang.',
                        ]);
                    }

                    $recoveredMissingClockOut = true;
                }

                $isCrossDayOvertime = $locked->work_date->toDateString() !== $now->toDateString()
                    && ! ($locked->shift?->isOvernightShift() ?? false);

                // Persist check-out strictly in the dedicated attendance_checkouts table (never late, zero penalty).
                AttendanceCheckout::query()->create([
                    'user_id' => $user->id,
                    'attendance_id' => $locked->id,
                    'shift_id' => $locked->shift_id,
                    'office_id' => $clockOutOffice->id,
                    'work_date' => $locked->work_date->toDateString(),
                    'checked_out_at' => $now,
                    'lat_out' => $latitude,
                    'lng_out' => $longitude,
                    'accuracy_out' => $accuracy,
                    'distance_out_meters' => $geofence['distance_meters'],
                    'photo_out_path' => $storedPhotoPath,
                    'is_late' => false,
                    'late_minutes' => 0,
                    'notes' => $isCrossDayOvertime
                        ? 'Absen pulang lembur lintas hari tercatat sesuai jadwal shift.'
                        : 'Absen pulang tercatat sesuai jadwal shift.',
                ]);

                if ($recoveredMissingClockOut) {
                    $locked->update(['is_missing_clock_out' => false]);
                    $this->penaltyService->clearMissingClockOutPenalty($locked);
                }

                if ($livenessFlag['flagged'] && ! $locked->is_flagged) {
                    $locked->update([
                        'is_flagged' => true,
                        'flag_reason' => $livenessFlag['reason'],
                    ]);
                }

                return $locked->fresh(['user', 'office', 'clockOutOffice', 'checkout.office', 'shift']);
            });

            if ($recoveredMissingClockOut || $livenessFlag['flagged']) {
                Cache::forget('admin.nav.badges');
            }
            NotificationBellService::flushCache();

            $this->telegramNotificationService->dispatchAttendanceNotification($completed, 'clock_out');

            return $completed;
        } catch (Throwable $exception) {
            $this->photoService->deleteQuietly($storedPhotoPath);

            throw $exception;
        }
    }

    /**
     * Build schedule and status metadata for Night Shift midnight checkpoints (NOC: 03:00 & 06:00, Helpdesk: 04:00 & 07:00).
     *
     * @return array{
     *     eligible: bool,
     *     slots: array<int, array{
     *         slot: int,
     *         target_time: string,
     *         target_at: CarbonImmutable,
     *         open_from: CarbonImmutable,
     *         close_at: CarbonImmutable,
     *         recorded_at: ?CarbonImmutable,
     *         late_minutes: int,
     *         photo_url: ?string
     *     }>
     * }|null
     */
    public function resolveMidnightCheckpointSchedule(User $user, ?Attendance $attendance): ?array
    {
        if (! $user->hasMidnightCheckpoints() || $attendance === null) {
            return null;
        }

        $attendance->loadMissing('shift');
        $shift = $attendance->shift;

        if ($shift === null || ! $shift->isNightShift()) {
            return null;
        }

        $targets = $user->midnightCheckpointTargets();
        if ($targets === null) {
            return null;
        }

        $timezone = config('app.timezone', 'Asia/Jakarta');
        $workDate = $attendance->work_date->toDateString();
        $bounds = $shift->windowBoundsForAttendance($workDate, $attendance->clock_in_at, $timezone);
        $shiftStart = $bounds['start'];
        $shiftEnd = $bounds['end'];
        $targetBaseDate = $shiftStart->toDateString();

        $targetMoments = [];
        foreach ([1, 2] as $slot) {
            $targetTime = $targets[$slot];
            $candidate = CarbonImmutable::parse("{$targetBaseDate} {$targetTime}:00", $timezone);
            if ($candidate->lessThanOrEqualTo($shiftStart)) {
                $candidate = $candidate->addDay();
            }
            $targetMoments[$slot] = $candidate;
        }

        $noonCloseAt = $targetMoments[1]->startOfDay()->setTime(12, 0, 0);
        $baseCloseAt = $shiftEnd->greaterThan($targetMoments[2])
            ? $shiftEnd->addHours(MissingClockOutService::OVERNIGHT_TOLERANCE_HOURS)
            : $targetMoments[2]->addHours(MissingClockOutService::OVERNIGHT_TOLERANCE_HOURS);
        $windowCloseAt = $baseCloseAt->greaterThan($noonCloseAt) ? $baseCloseAt : $noonCloseAt;

        $slots = [];
        foreach ([1, 2] as $slot) {
            $targetAt = $targetMoments[$slot];
            $earlyOpen = $targetAt->subMinutes(self::MIDNIGHT_CHECK_EARLY_WINDOW_MINUTES);
            $openFrom = $earlyOpen->lessThan($shiftStart) ? $shiftStart : $earlyOpen;

            $recordedAt = $slot === 2 ? $attendance->midnight_check_2_at : $attendance->midnight_check_1_at;
            $lateMinutes = (int) ($slot === 2 ? $attendance->midnight_check_2_late_minutes : $attendance->midnight_check_1_late_minutes);
            $photoUrl = $slot === 2 ? $attendance->photoMidnightCheck2Url() : $attendance->photoMidnightCheck1Url();

            $slots[$slot] = [
                'slot' => $slot,
                'target_time' => $targets[$slot],
                'target_at' => $targetAt,
                'open_from' => $openFrom,
                'close_at' => $windowCloseAt,
                'recorded_at' => $recordedAt !== null ? CarbonImmutable::instance($recordedAt)->setTimezone($timezone) : null,
                'late_minutes' => $lateMinutes,
                'photo_url' => $photoUrl,
            ];
        }

        return [
            'eligible' => true,
            'slots' => $slots,
        ];
    }

    /**
     * Record a penalty-free Night Shift midnight checkpoint (slot 1 or 2) for NOC and Helpdesk divisions.
     *
     * @throws ValidationException
     */
    public function recordMidnightCheck(
        User $user,
        int $slot,
        float $latitude,
        float $longitude,
        float $accuracy,
        UploadedFile $photo,
        ?CarbonInterface $serverNow = null,
        bool $clientStamped = false,
        ?string $livenessStatus = null,
        ?string $livenessChallenges = null,
        ?int $livenessScore = null,
        ?string $faceDescriptor = null
    ): Attendance {
        if (! in_array($slot, [1, 2], true)) {
            throw ValidationException::withMessages([
                'slot' => 'Slot Absen Tengah Malam hanya tersedia untuk Checkpoint 1 atau 2.',
            ]);
        }

        if (! $user->hasMidnightCheckpoints()) {
            throw ValidationException::withMessages([
                'attendance' => 'Absen Tengah Malam hanya berlaku untuk karyawan divisi NOC dan Helpdesk pada Shift Malam.',
            ]);
        }

        $now = CarbonImmutable::instance($serverNow ?? now())->setTimezone(config('app.timezone', 'Asia/Jakarta'));

        $this->assertAcceptableAccuracy($accuracy);
        $livenessFlag = $this->validateLivenessAndFaceMatch($user, $livenessStatus, $livenessChallenges, $livenessScore, $faceDescriptor);

        $openAttendance = $this->findActiveOpenSession($user, $now);

        if ($openAttendance === null) {
            throw ValidationException::withMessages([
                'attendance' => 'Tidak ditemukan sesi Shift Malam yang sedang aktif. Lakukan Absen Masuk terlebih dahulu.',
            ]);
        }

        $schedule = $this->resolveMidnightCheckpointSchedule($user, $openAttendance);

        if ($schedule === null) {
            throw ValidationException::withMessages([
                'attendance' => 'Absen Tengah Malam hanya tersedia saat Anda menjalankan Shift Malam.',
            ]);
        }

        $slotInfo = $schedule['slots'][$slot];

        if ($now->lessThan($slotInfo['open_from'])) {
            throw ValidationException::withMessages([
                'attendance' => "Absen Tengah Malam {$slot} (target {$slotInfo['target_time']} WIB) baru dibuka mulai pukul {$slotInfo['open_from']->format('H:i')} WIB.",
            ]);
        }

        if ($now->greaterThan($slotInfo['close_at'])) {
            throw ValidationException::withMessages([
                'attendance' => "Batas waktu pengisian Absen Tengah Malam {$slot} untuk sesi Shift Malam ini telah berakhir.",
            ]);
        }

        $allowedOffices = $this->resolveAllowedOfficeLocations($user, $openAttendance);
        $geofence = $this->geofenceService->evaluateMultiple($user, $allowedOffices, $latitude, $longitude);
        $checkpointOffice = $geofence['office'];

        if (! $geofence['allowed']) {
            throw ValidationException::withMessages([
                'location' => $this->formatGeofenceRejectionMessage($geofence['candidates'], 'Absen Tengah Malam ditolak.'),
            ]);
        }

        // Night Shift checkpoints before 12:00 WIB are strictly never marked as late and incur zero penalty.
        $checkpointLateMinutes = ($now->hour < 12)
            ? 0
            : ($now->greaterThan($slotInfo['target_at'])
                ? (int) ceil($slotInfo['target_at']->diffInSeconds($now) / 60)
                : 0);

        $storedPhotoPath = $this->photoService->store($photo, $now, $clientStamped);

        try {
            $updated = DB::transaction(function () use (
                $openAttendance,
                $checkpointOffice,
                $slot,
                $now,
                $latitude,
                $longitude,
                $geofence,
                $storedPhotoPath,
                $checkpointLateMinutes,
                $livenessFlag
            ): Attendance {
                $locked = Attendance::query()
                    ->with('checkout')
                    ->whereKey($openAttendance->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->hasCheckedOut()) {
                    throw ValidationException::withMessages([
                        'attendance' => 'Sesi absensi pulang sudah tercatat, Absen Tengah Malam tidak dapat ditambahkan lagi.',
                    ]);
                }

                if ($locked->is_missing_clock_out) {
                    throw ValidationException::withMessages([
                        'attendance' => 'Sesi absensi sebelumnya sudah ditandai tidak absen pulang saat ganti hari.',
                    ]);
                }

                $recordedCol = "midnight_check_{$slot}_at";
                if ($locked->{$recordedCol} !== null) {
                    $existingTime = $locked->{$recordedCol}->format('H:i');

                    throw ValidationException::withMessages([
                        'attendance' => "Absen Tengah Malam {$slot} sudah tercatat sebelumnya pada pukul {$existingTime} WIB.",
                    ]);
                }

                // Intentionally penalty-free: never invoke PenaltyService or alter primary clock-in late_minutes.
                $midnightPayload = [
                    "midnight_check_{$slot}_at" => $now,
                    "midnight_check_{$slot}_lat" => $latitude,
                    "midnight_check_{$slot}_lng" => $longitude,
                    "midnight_check_{$slot}_distance_meters" => $geofence['distance_meters'],
                    "midnight_check_{$slot}_office_id" => $checkpointOffice->id,
                    "midnight_check_{$slot}_photo_path" => $storedPhotoPath,
                    "midnight_check_{$slot}_late_minutes" => $checkpointLateMinutes,
                ];
                if ($livenessFlag['flagged'] && ! $locked->is_flagged) {
                    $midnightPayload['is_flagged'] = true;
                    $midnightPayload['flag_reason'] = $livenessFlag['reason'];
                }
                $locked->update($midnightPayload);

                return $locked->fresh(['user', 'office', 'clockOutOffice', 'midnightCheck1Office', 'midnightCheck2Office', 'shift']);
            });

            if ($livenessFlag['flagged']) {
                Cache::forget('admin.nav.badges');
            }
            NotificationBellService::flushCache();

            $this->telegramNotificationService->dispatchAttendanceNotification($updated, "midnight_check_{$slot}");

            return $updated;
        } catch (Throwable $exception) {
            $this->photoService->deleteQuietly($storedPhotoPath);

            throw $exception;
        }
    }

    /**
     * @param  list<array{office: OfficeLocation, distance_meters: int, radius_meters: int, within_radius: bool}>  $candidates
     */
    private function formatGeofenceRejectionMessage(array $candidates, string $suffix): string
    {
        if (count($candidates) === 1) {
            $only = $candidates[0];

            return "Anda berada {$only['distance_meters']} meter dari {$only['office']->name} (maksimal radius {$only['radius_meters']} meter). {$suffix}";
        }

        $details = array_map(
            static fn (array $item): string => "{$item['office']->name}: {$item['distance_meters']}m (maks {$item['radius_meters']}m)",
            $candidates
        );

        return 'Anda berada di luar radius semua lokasi yang diizinkan ('.implode('; ', $details)."). {$suffix}";
    }

    /**
     * @throws ValidationException
     */
    private function assertMinimumClockOutTimeReached(Attendance $attendance, CarbonImmutable $now): void
    {
        $minClockOutAt = $this->resolveMinimumClockOutAt($attendance);

        if ($minClockOutAt === null || $now->greaterThanOrEqualTo($minClockOutAt)) {
            return;
        }

        $shiftName = $attendance->shift?->name ?? 'kerja';
        $scheduleLabel = $minClockOutAt->toDateString() !== $now->toDateString()
            ? $minClockOutAt->translatedFormat('d M Y').' pukul '.$minClockOutAt->format('H:i').' WIB'
            : 'pukul '.$minClockOutAt->format('H:i').' WIB';

        throw ValidationException::withMessages([
            'attendance' => "Belum waktunya absen pulang. Jam pulang Shift {$shiftName} adalah {$scheduleLabel}.",
        ]);
    }

    /**
     * Flag both accounts when two distinct users clock in with identical IP and User-Agent under 5 minutes apart.
     *
     * @return array{is_flagged: bool, flag_reason: ?string}
     */
    private function detectAndFlagSharedDevice(
        User $user,
        ?string $ipAddress,
        ?string $deviceInfo,
        CarbonImmutable $now
    ): array {
        if ($ipAddress === null || $ipAddress === '' || $deviceInfo === null || $deviceInfo === '') {
            return ['is_flagged' => false, 'flag_reason' => null];
        }

        $suspiciousPeers = Attendance::query()
            ->where('user_id', '!=', $user->id)
            ->where('ip_address', $ipAddress)
            ->where('device_info', $deviceInfo)
            ->whereNotNull('clock_in_at')
            ->where('clock_in_at', '>', $now->subMinutes(self::ANTI_FRAUD_WINDOW_MINUTES))
            ->where('clock_in_at', '<=', $now)
            ->get(['id']);

        if ($suspiciousPeers->isEmpty()) {
            return ['is_flagged' => false, 'flag_reason' => null];
        }

        Attendance::query()
            ->whereIn('id', $suspiciousPeers->pluck('id'))
            ->where('is_flagged', false)
            ->update([
                'is_flagged' => true,
                'flag_reason' => self::ANTI_FRAUD_REASON,
            ]);

        return [
            'is_flagged' => true,
            'flag_reason' => self::ANTI_FRAUD_REASON,
        ];
    }

    private function archivePriorClockInAttempts(Attendance $attendance, CarbonImmutable $supersededAt): void
    {
        if (! $attendance->clockInLogs()->exists() && $attendance->clock_in_at !== null) {
            AttendanceClockInLog::query()->create([
                'attendance_id' => $attendance->id,
                'user_id' => $attendance->user_id,
                'office_id' => $attendance->office_id,
                'shift_id' => $attendance->shift_id,
                'work_date' => $attendance->work_date->toDateString(),
                'attempt_number' => max(1, (int) ($attendance->clock_in_count ?? 1)),
                'clock_in_at' => $attendance->clock_in_at,
                'lat_in' => $attendance->lat_in,
                'lng_in' => $attendance->lng_in,
                'accuracy_in' => $attendance->accuracy_in,
                'distance_in_meters' => $attendance->distance_in_meters,
                'photo_in_path' => $attendance->photo_in_path,
                'late_minutes' => $attendance->late_minutes,
                'status' => $attendance->status,
                'device_info' => $attendance->device_info,
                'ip_address' => $attendance->ip_address,
                'is_flagged' => (bool) $attendance->is_flagged,
                'flag_reason' => $attendance->flag_reason,
                'is_latest' => false,
                'superseded_at' => $supersededAt,
            ]);
        }

        $attendance->clockInLogs()
            ->where('is_latest', true)
            ->update([
                'is_latest' => false,
                'superseded_at' => $supersededAt,
            ]);
    }

    private function recordClockInLog(Attendance $attendance, int $attemptNumber): void
    {
        AttendanceClockInLog::query()->create([
            'attendance_id' => $attendance->id,
            'user_id' => $attendance->user_id,
            'office_id' => $attendance->office_id,
            'shift_id' => $attendance->shift_id,
            'work_date' => $attendance->work_date->toDateString(),
            'attempt_number' => $attemptNumber,
            'clock_in_at' => $attendance->clock_in_at,
            'lat_in' => $attendance->lat_in,
            'lng_in' => $attendance->lng_in,
            'accuracy_in' => $attendance->accuracy_in,
            'distance_in_meters' => $attendance->distance_in_meters,
            'photo_in_path' => $attendance->photo_in_path,
            'late_minutes' => $attendance->late_minutes,
            'status' => $attendance->status,
            'device_info' => $attendance->device_info,
            'ip_address' => $attendance->ip_address,
            'is_flagged' => (bool) $attendance->is_flagged,
            'flag_reason' => $attendance->flag_reason,
            'is_latest' => true,
            'superseded_at' => null,
        ]);
    }

    /**
     * Enforce both active liveness and 1:1 enrolled face matching (when the account has enrolled face vectors).
     *
     * @return array{flagged: bool, reason: ?string}
     *
     * @throws ValidationException
     */
    private function validateLivenessAndFaceMatch(
        User $user,
        ?string $livenessStatus,
        ?string $livenessChallenges,
        ?int $livenessScore,
        ?string $faceDescriptor
    ): array {
        $livenessFlag = $this->validateLivenessPayload($livenessStatus, $livenessChallenges, $livenessScore);
        $faceMatch = $this->faceRecognitionService->verifyProbeForUser($user, $faceDescriptor, $livenessStatus);

        if (! $faceMatch['flagged']) {
            return $livenessFlag;
        }

        $reasons = array_values(array_filter([
            $livenessFlag['reason'],
            $faceMatch['reason'],
        ]));

        return [
            'flagged' => true,
            'reason' => implode('; ', $reasons),
        ];
    }

    /**
     * Enforce server-side anti-spoofing liveness validation and auto-flag devices that could not run local ML.
     *
     * @return array{flagged: bool, reason: ?string}
     *
     * @throws ValidationException
     */
    public function validateLivenessPayload(
        ?string $livenessStatus,
        ?string $livenessChallenges,
        ?int $livenessScore
    ): array {
        if ($livenessStatus === null || $livenessStatus === '') {
            return ['flagged' => false, 'reason' => null];
        }

        if (in_array($livenessStatus, ['failed', 'spoof_suspected'], true)) {
            throw ValidationException::withMessages([
                'photo' => 'Verifikasi keaslian wajah gagal (terindikasi foto atau layar HP lain). Arahkan wajah asli Anda dan ikuti instruksi gerakan.',
            ]);
        }

        if ($livenessStatus === 'fallback') {
            return [
                'flagged' => true,
                'reason' => self::LIVENESS_FALLBACK_REASON,
            ];
        }

        $completed = array_values(array_unique(array_filter(
            array_map('trim', explode(',', (string) ($livenessChallenges ?? ''))),
            static fn (string $token): bool => in_array($token, self::ALLOWED_LIVENESS_CHALLENGES, true)
        )));

        $hasMinimumChallenges = count($completed) >= 1;
        if (! $hasMinimumChallenges || ($livenessScore ?? 0) < 60) {
            throw ValidationException::withMessages([
                'photo' => 'Verifikasi wajah belum selesai. Lakukan 1 gerakan singkat di depan kamera lalu ambil foto.',
            ]);
        }

        return ['flagged' => false, 'reason' => null];
    }

    /**
     * @throws ValidationException
     */
    private function assertAcceptableAccuracy(float $accuracy): void
    {
        if ($accuracy > self::MAX_ACCURACY_METERS) {
            throw ValidationException::withMessages([
                'accuracy' => 'Akurasi GPS terlalu rendah ('.round($accuracy).' meter, maksimal 100 meter). Pindah ke area terbuka lalu muat ulang lokasi.',
            ]);
        }
    }
}
