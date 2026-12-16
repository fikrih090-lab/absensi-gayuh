<?php

namespace App\Http\Controllers\Employee;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\ClockInRequest;
use App\Http\Requests\Employee\ClockOutRequest;
use App\Http\Requests\Employee\EnrollFaceRequest;
use App\Http\Requests\Employee\MidnightCheckRequest;
use App\Models\Attendance;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\FaceRecognitionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly FaceRecognitionService $faceRecognitionService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $user->loadMissing(['defaultOffice', 'secondaryOffice']);
        $now = CarbonImmutable::now(config('app.timezone', 'Asia/Jakarta'));

        $openSession = $this->attendanceService->findActiveOpenSession($user, $now);

        $allowedOffices = collect();
        try {
            $allowedOffices = $this->attendanceService->resolveAllowedOfficeLocations($user, $openSession);
        } catch (ValidationException) {
            $allowedOffices = collect();
        }

        $office = $allowedOffices->first();

        $shiftContext = null;
        try {
            $shiftContext = $this->attendanceService->resolveShiftContextForClockIn($user, $now);
        } catch (ValidationException) {
            $shiftContext = null;
        }

        $activeAttendance = $openSession ?? (
            $shiftContext !== null
            ? $user->attendances()->with(['office', 'clockOutOffice', 'checkout.office', 'shift'])->forDate($shiftContext['work_date'])->first()
            : null
        );

        $isDynamicShift = $user->hasDynamicShiftRotation();

        // Always prioritize the active open attendance's shift; otherwise use the current time-based shift context
        // for dynamic shift users so a completed daytime shift does not lock out Night Shift selection.
        $activeShift = $openSession?->shift
            ?? ($isDynamicShift ? ($shiftContext['shift'] ?? $activeAttendance?->shift) : ($activeAttendance?->shift ?? ($shiftContext['shift'] ?? null)))
            ?? null;

        $shiftOptions = $isDynamicShift
            ? $this->attendanceService->getDynamicShiftOptionsForMoment($now, $activeShift?->id)
            : [];

        $mode = 'completed';
        if ($openSession !== null) {
            $mode = 'clock_out';
        } elseif ($activeAttendance === null || $activeAttendance->clock_in_at === null) {
            $mode = 'clock_in';
        }

        $workDate = $openSession?->work_date
            ?? ($shiftContext !== null ? CarbonImmutable::parse($shiftContext['work_date'], config('app.timezone', 'Asia/Jakarta')) : $now);

        $minClockOutAt = $openSession !== null
            ? $this->attendanceService->resolveMinimumClockOutAt($openSession)
            : null;
        $minClockOutLabel = $this->formatClockOutLabel($minClockOutAt, $now);
        $checkpointAttendance = $openSession
            ?? ($activeAttendance !== null && $activeAttendance->requiresMidnightCheckpoints() ? $activeAttendance : null);
        $midnightCheckpointPayload = $this->buildMidnightCheckpointPayload($user, $checkpointAttendance);

        $isHrd = $user->isHrd();

        return view('employee.attendance.index', [
            'user' => $user,
            'now' => $now,
            'office' => $office,
            'allowedOffices' => $allowedOffices,
            'shift' => $activeShift,
            'isDynamicShift' => $isDynamicShift,
            'shiftOptions' => $shiftOptions,
            'workDate' => $workDate,
            'activeAttendance' => $activeAttendance,
            'hasOpenSession' => $openSession !== null,
            'isCrossDayOpenSession' => $openSession !== null && $openSession->work_date->toDateString() !== $now->toDateString(),
            'clockInCount' => (int) ($activeAttendance?->clock_in_count ?? 0),
            'minClockOutTimestampMs' => $minClockOutAt !== null ? $minClockOutAt->timestamp * 1000 : null,
            'minClockOutLabel' => $minClockOutLabel,
            'midnightCheckpoints' => $midnightCheckpointPayload,
            'mode' => $mode,
            'pageTitle' => $isHrd ? 'Absensi Saya (Live Selfie)' : 'Absensi Live Selfie',
            'clockInRoute' => $isHrd ? route('admin.attendance.clock-in') : route('employee.attendance.clock-in'),
            'clockOutRoute' => $isHrd ? route('admin.attendance.clock-out') : route('employee.attendance.clock-out'),
            'midnightCheckRoute' => $isHrd ? route('admin.attendance.midnight-check') : route('employee.attendance.midnight-check'),
            'enrollFaceRoute' => $isHrd ? route('admin.attendance.enroll-face') : route('employee.attendance.enroll-face'),
            'faceEnrolled' => $user->hasFaceEnrolled(),
            'faceEnrolledAtLabel' => $user->face_enrolled_at?->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i'),
            'faceDescriptors' => $user->hasFaceEnrolled() ? $user->face_descriptors : [],
            'historyRoute' => $isHrd ? route('admin.attendance.history') : route('employee.attendance.history'),
            'brandLogoUrl' => asset('images/logo-gayuh.png'),
            'brandLogoFallbackUrl' => asset('images/logo-gayuh.webp'),
        ]);
    }

    public function clockIn(ClockInRequest $request): JsonResponse
    {
        $requestedShiftId = $request->validated('shift_id');

        $attendance = $this->attendanceService->clockIn(
            user: $request->user(),
            latitude: (float) $request->validated('latitude'),
            longitude: (float) $request->validated('longitude'),
            accuracy: (float) $request->validated('accuracy'),
            photo: $request->file('photo'),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            shiftId: $requestedShiftId !== null ? (int) $requestedShiftId : null,
            clientStamped: $request->boolean('client_stamped'),
            livenessStatus: $request->validated('liveness_status'),
            livenessChallenges: $request->validated('liveness_challenges'),
            livenessScore: $request->filled('liveness_score') ? (int) $request->validated('liveness_score') : null,
            faceDescriptor: $request->validated('face_descriptor'),
        );

        $now = CarbonImmutable::now(config('app.timezone', 'Asia/Jakarta'));
        $minClockOutAt = $this->attendanceService->resolveMinimumClockOutAt($attendance);
        $clockInCount = max(1, (int) ($attendance->clock_in_count ?? 1));
        $isReclockIn = $clockInCount > 1;

        return response()->json([
            'message' => $isReclockIn
                ? "Absensi masuk ulang (#{$clockInCount}) berhasil dicatat. Data terbaru menjadi absen resmi hari ini."
                : 'Absensi masuk berhasil dicatat.',
            'data' => [
                'id' => $attendance->id,
                'work_date' => $attendance->work_date->toDateString(),
                'work_date_label' => $attendance->work_date->translatedFormat('d M Y'),
                'clock_in_at' => $attendance->clock_in_at?->format('H:i:s'),
                'clock_in_count' => $clockInCount,
                'is_reclock_in' => $isReclockIn,
                'status' => $attendance->status->value,
                'status_label' => $attendance->status->label(),
                'late_minutes' => $attendance->late_minutes,
                'distance_in_meters' => $attendance->distance_in_meters,
                'office_name' => $attendance->office?->name,
                'shift_id' => $attendance->shift_id,
                'shift_name' => $attendance->shift?->name,
                'shift_range' => $attendance->shift?->formattedTimeRange(),
                'shift_tolerance_minutes' => $attendance->shift?->late_tolerance_minutes,
                'is_overnight' => $attendance->shift?->isOvernightShift() ?? false,
                'is_night' => $attendance->shift?->isNightShift() ?? false,
                'min_clock_out_timestamp_ms' => $minClockOutAt !== null ? $minClockOutAt->timestamp * 1000 : null,
                'min_clock_out_label' => $this->formatClockOutLabel($minClockOutAt, $now),
                'midnight_checkpoints' => $this->buildMidnightCheckpointPayload($request->user(), $attendance),
                'photo_in_url' => $attendance->photoInUrl(),
                'is_flagged' => $attendance->is_flagged,
            ],
        ], 201);
    }

    public function clockOut(ClockOutRequest $request): JsonResponse
    {
        $attendance = $this->attendanceService->clockOut(
            user: $request->user(),
            latitude: (float) $request->validated('latitude'),
            longitude: (float) $request->validated('longitude'),
            accuracy: (float) $request->validated('accuracy'),
            photo: $request->file('photo'),
            clientStamped: $request->boolean('client_stamped'),
            livenessStatus: $request->validated('liveness_status'),
            livenessChallenges: $request->validated('liveness_challenges'),
            livenessScore: $request->filled('liveness_score') ? (int) $request->validated('liveness_score') : null,
            faceDescriptor: $request->validated('face_descriptor'),
        );

        $clockOutAt = $attendance->resolvedClockOutAt();
        $clockOutOffice = $attendance->resolvedClockOutOffice() ?? $attendance->office;

        return response()->json([
            'message' => 'Absensi pulang berhasil dicatat.',
            'data' => [
                'id' => $attendance->id,
                'checkout_id' => $attendance->checkout?->id,
                'work_date' => $attendance->work_date->toDateString(),
                'clock_in_at' => $attendance->clock_in_at?->format('H:i:s'),
                'clock_out_at' => $clockOutAt?->format('H:i:s'),
                'checked_out_at' => $clockOutAt?->format('H:i:s'),
                'is_late' => false,
                'late_minutes' => 0,
                'shift_id' => $attendance->shift_id,
                'shift_name' => $attendance->shift?->name,
                'shift_range' => $attendance->shift?->formattedTimeRange(),
                'office_name' => $clockOutOffice?->name,
                'clock_in_office_name' => $attendance->office?->name,
                'clock_out_office_name' => $clockOutOffice?->name,
                'distance_out_meters' => $attendance->resolvedDistanceOutMeters(),
                'status_label' => 'Absen Pulang Tercatat',
                'work_duration' => $attendance->formattedWorkDuration(),
                'photo_out_url' => $attendance->photoOutUrl(),
            ],
        ], 200);
    }

    public function midnightCheck(MidnightCheckRequest $request): JsonResponse
    {
        $slot = (int) $request->validated('slot');

        $attendance = $this->attendanceService->recordMidnightCheck(
            user: $request->user(),
            slot: $slot,
            latitude: (float) $request->validated('latitude'),
            longitude: (float) $request->validated('longitude'),
            accuracy: (float) $request->validated('accuracy'),
            photo: $request->file('photo'),
            clientStamped: $request->boolean('client_stamped'),
            livenessStatus: $request->validated('liveness_status'),
            livenessChallenges: $request->validated('liveness_challenges'),
            livenessScore: $request->filled('liveness_score') ? (int) $request->validated('liveness_score') : null,
            faceDescriptor: $request->validated('face_descriptor'),
        );

        $recordedAt = $slot === 2 ? $attendance->midnight_check_2_at : $attendance->midnight_check_1_at;
        $lateMinutes = (int) ($slot === 2 ? $attendance->midnight_check_2_late_minutes : $attendance->midnight_check_1_late_minutes);
        $distanceMeters = $slot === 2 ? $attendance->midnight_check_2_distance_meters : $attendance->midnight_check_1_distance_meters;
        $checkpointOffice = $slot === 2
            ? ($attendance->midnightCheck2Office ?? $attendance->office)
            : ($attendance->midnightCheck1Office ?? $attendance->office);
        $photoUrl = $slot === 2 ? $attendance->photoMidnightCheck2Url() : $attendance->photoMidnightCheck1Url();
        $targets = $request->user()->midnightCheckpointTargets();
        $targetTime = $targets[$slot] ?? '-';

        return response()->json([
            'message' => "Absen Tengah Malam {$slot} (target {$targetTime} WIB) berhasil dicatat (Shift Malam, bebas telat & denda).",
            'data' => [
                'id' => $attendance->id,
                'slot' => $slot,
                'target_time' => $targetTime,
                'recorded_at' => $recordedAt?->format('H:i:s'),
                'is_late' => false,
                'late_minutes' => $lateMinutes,
                'distance_meters' => $distanceMeters,
                'office_name' => $checkpointOffice?->name,
                'penalty_amount' => 0,
                'shift_name' => $attendance->shift?->name,
                'photo_url' => $photoUrl,
                'midnight_checkpoints' => $this->buildMidnightCheckpointPayload($request->user(), $attendance),
            ],
        ], 201);
    }

    public function enrollFace(EnrollFaceRequest $request): JsonResponse
    {
        $this->attendanceService->validateLivenessPayload(
            $request->validated('liveness_status'),
            $request->validated('liveness_challenges'),
            (int) $request->validated('liveness_score')
        );

        $updated = $this->faceRecognitionService->enroll(
            user: $request->user(),
            rawDescriptors: $request->validated('descriptors'),
            actor: $request->user(),
        );

        return response()->json([
            'message' => 'Data wajah berhasil didaftarkan (1 kali). Absensi berikutnya otomatis mencocokkan wajah Anda.',
            'data' => [
                'face_enrolled' => true,
                'samples_count' => $updated->faceDescriptorsCount(),
                'enrolled_at' => $updated->face_enrolled_at?->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i'),
                'descriptors' => $updated->face_descriptors ?? [],
            ],
        ], 201);
    }

    public function history(Request $request): View
    {
        $user = $request->user();
        $monthParam = (string) $request->query('month', now()->format('Y-m'));
        $timezone = config('app.timezone', 'Asia/Jakarta');

        try {
            $selectedMonth = CarbonImmutable::createFromFormat('Y-m', $monthParam, $timezone)->startOfMonth();
        } catch (\Throwable) {
            $selectedMonth = CarbonImmutable::now($timezone)->startOfMonth();
        }

        $attendances = $user->attendances()
            ->with(['user:id,division', 'office:id,name', 'clockOutOffice:id,name', 'checkout.office:id,name', 'shift:id,name,start_time,end_time,is_overnight'])
            ->betweenDates($selectedMonth->startOfMonth(), $selectedMonth->endOfMonth())
            ->orderByDesc('work_date')
            ->orderByDesc('clock_in_at')
            ->get();

        $totalWorkMinutes = (int) $attendances->sum(fn ($att): int => $att->workDurationMinutes() ?? 0);

        $isHrd = $user->isHrd();

        return view('employee.attendance.history', [
            'pageTitle' => $isHrd ? 'Riwayat Absensi Saya' : 'Riwayat Absensi',
            'historyRoute' => $isHrd ? route('admin.attendance.history') : route('employee.attendance.history'),
            'attendanceRoute' => $isHrd ? route('admin.attendance.self') : route('employee.attendance.index'),
            'selectedMonth' => $selectedMonth,
            'monthInputValue' => $selectedMonth->format('Y-m'),
            'attendances' => $attendances,
            'summary' => [
                'total_days' => $attendances->whereIn('status', [
                    AttendanceStatus::Present,
                    AttendanceStatus::Late,
                    AttendanceStatus::FieldDuty,
                ])->count(),
                'late_days' => $attendances->where('status', AttendanceStatus::Late)->count(),
                'total_late_minutes' => (int) $attendances->sum('late_minutes'),
                'formatted_total_hours' => sprintf('%dj %dm', intdiv($totalWorkMinutes, 60), $totalWorkMinutes % 60),
            ],
        ]);
    }

    private function formatClockOutLabel(?CarbonImmutable $minClockOutAt, CarbonImmutable $now): ?string
    {
        if ($minClockOutAt === null) {
            return null;
        }

        if ($minClockOutAt->toDateString() !== $now->toDateString()) {
            return $minClockOutAt->translatedFormat('d M Y').' '.$minClockOutAt->format('H:i');
        }

        return $minClockOutAt->format('H:i');
    }

    /**
     * @return array{
     *     eligible: bool,
     *     slots: array<int, array{
     *         slot: int,
     *         target_time: string,
     *         open_from_ms: int,
     *         open_from_label: string,
     *         close_at_ms: int,
     *         recorded_at: ?string,
     *         late_minutes: int,
     *         photo_url: ?string
     *     }>
     * }|null
     */
    private function buildMidnightCheckpointPayload(User $user, ?Attendance $attendance): ?array
    {
        $schedule = $this->attendanceService->resolveMidnightCheckpointSchedule($user, $attendance);

        if ($schedule === null) {
            return null;
        }

        $slots = [];
        foreach ($schedule['slots'] as $slotNumber => $info) {
            $slots[$slotNumber] = [
                'slot' => $slotNumber,
                'target_time' => $info['target_time'],
                'open_from_ms' => $info['open_from']->timestamp * 1000,
                'open_from_label' => $info['open_from']->format('H:i'),
                'close_at_ms' => $info['close_at']->timestamp * 1000,
                'recorded_at' => $info['recorded_at']?->format('H:i:s'),
                'late_minutes' => $info['late_minutes'],
                'photo_url' => $info['photo_url'],
            ];
        }

        return [
            'eligible' => true,
            'slots' => $slots,
        ];
    }
}
