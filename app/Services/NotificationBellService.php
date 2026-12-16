<?php

namespace App\Services;

use App\Enums\LeaveStatus;
use App\Enums\OvertimeStatus;
use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class NotificationBellService
{
    public const string VERSION_CACHE_KEY = 'notif.bell.version';

    private const int TTL_SECONDS = 30;

    /**
     * @var array<string, array{items: list<array<string, string>>, total: int}>
     */
    private array $resolved = [];

    public function __construct(
        private readonly AttendanceService $attendanceService,
    ) {}

    public static function flushCache(): void
    {
        $nextVersion = ((int) Cache::get(self::VERSION_CACHE_KEY, 1)) + 1;
        Cache::forever(self::VERSION_CACHE_KEY, $nextVersion);
    }

    public function forget(): void
    {
        $this->resolved = [];
        self::flushCache();
    }

    /**
     * @return array{
     *     items: list<array{
     *         id: string,
     *         category: string,
     *         title: string,
     *         description: string,
     *         time_label: string,
     *         tone: string,
     *         url: string
     *     }>,
     *     total: int
     * }
     */
    public function forUser(?User $user): array
    {
        if ($user === null) {
            return ['items' => [], 'total' => 0];
        }

        $version = (int) Cache::get(self::VERSION_CACHE_KEY, 1);
        $scope = $user->isManagement() ? 'mgmt' : 'emp';
        $cacheKey = sprintf('notif.bell.v%d.%s.u%d', $version, $scope, $user->id);

        if (isset($this->resolved[$cacheKey])) {
            return $this->resolved[$cacheKey];
        }

        $this->resolved[$cacheKey] = Cache::remember($cacheKey, self::TTL_SECONDS, function () use ($user, $scope): array {
            $timezone = config('app.timezone', 'Asia/Jakarta');
            $now = CarbonImmutable::now($timezone);

            if ($scope === 'mgmt') {
                return $this->forManagement($user, $now);
            }

            return $this->forEmployee($user, $now);
        });

        return $this->resolved[$cacheKey];
    }

    /**
     * @return array{items: list<array<string, string>>, total: int}
     */
    private function forManagement(User $user, CarbonImmutable $now): array
    {
        $items = [];

        if ($user->isHrd()) {
            $openSelf = $this->attendanceService->findActiveOpenSession($user, $now);

            if ($openSelf !== null) {
                $shiftEnd = $openSelf->shift?->windowBoundsForAttendance(
                    $openSelf->work_date->toDateString(),
                    $openSelf->clock_in_at,
                    $now->getTimezone()->getName()
                )['end'];
                $readyToClockOut = $shiftEnd === null || $now->greaterThanOrEqualTo($shiftEnd);

                $items[] = [
                    'id' => 'hrd-open-att-'.$openSelf->id.'-'.($readyToClockOut ? 'ready' : 'active'),
                    'category' => 'Absensi Saya',
                    'title' => $readyToClockOut ? 'Waktunya Absen Pulang (HRD)' : 'Sesi Absensi Anda Sedang Aktif',
                    'description' => $readyToClockOut
                        ? 'Jam pulang shift Anda sudah tiba. Lakukan absen pulang sekarang.'
                        : 'Masuk tercatat pukul '.$openSelf->clock_in_at?->format('H:i').' WIB (Shift '.($openSelf->shift?->name ?? '-').').',
                    'time_label' => $openSelf->clock_in_at?->format('H:i').' WIB',
                    'tone' => $readyToClockOut ? 'accent' : 'info',
                    'url' => route('admin.attendance.self'),
                ];
            }
        }

        $pendingLeaves = LeaveRequest::query()
            ->with('user:id,name,division')
            ->pending()
            ->latest()
            ->limit(4)
            ->get();

        foreach ($pendingLeaves as $leave) {
            $items[] = [
                'id' => 'leave-pending-'.$leave->id,
                'category' => 'Persetujuan '.$leave->type->label(),
                'title' => ($leave->user?->name ?? 'Karyawan').' mengajukan '.$leave->type->label(),
                'description' => ($leave->user?->division ?? '-').' · '.$leave->start_date->format('d M').' - '.$leave->end_date->format('d M Y'),
                'time_label' => $leave->created_at?->diffForHumans() ?? 'Baru saja',
                'tone' => 'warning',
                'url' => route('admin.leaves.index'),
            ];
        }

        $pendingOvertimes = OvertimeRequest::query()
            ->with('user:id,name,division')
            ->pending()
            ->latest()
            ->limit(3)
            ->get();

        foreach ($pendingOvertimes as $overtime) {
            $items[] = [
                'id' => 'overtime-pending-'.$overtime->id,
                'category' => 'Persetujuan Lembur',
                'title' => ($overtime->user?->name ?? 'Karyawan').' mengajukan Lembur ('.$overtime->formattedDuration().')',
                'description' => ($overtime->user?->division ?? '-').' · '.$overtime->overtime_date->format('d M Y').' ('.$overtime->formattedTimeRange().')',
                'time_label' => $overtime->created_at?->diffForHumans() ?? 'Baru saja',
                'tone' => 'warning',
                'url' => route('admin.overtimes.index'),
            ];
        }

        $flaggedAttendances = Attendance::query()
            ->with('user:id,name,division')
            ->flagged()
            ->where('work_date', '>=', $now->subDays(7)->toDateString())
            ->latest('clock_in_at')
            ->limit(3)
            ->get();

        foreach ($flaggedAttendances as $att) {
            $items[] = [
                'id' => 'flagged-att-'.$att->id,
                'category' => 'Anomali Perangkat',
                'title' => 'Anomali absensi: '.($att->user?->name ?? 'Karyawan'),
                'description' => $att->flag_reason ?: 'Perlu verifikasi perangkat oleh HRD.',
                'time_label' => $att->work_date->format('d M').' '.($att->clock_in_at?->format('H:i') ?? ''),
                'tone' => 'warning',
                'url' => route('admin.dashboard', ['status' => 'flagged_recent']),
            ];
        }

        $missingClockOuts = Attendance::query()
            ->with(['user:id,name,division', 'shift:id,name,start_time,end_time,is_overnight', 'checkout'])
            ->missingClockOut()
            ->where('work_date', '>=', $now->subDays(30)->toDateString())
            ->latest('work_date')
            ->limit(6)
            ->get()
            ->filter(fn (Attendance $att): bool => $att->isEffectivelyMissingClockOut($now))
            ->take(3);

        foreach ($missingClockOuts as $att) {
            $items[] = [
                'id' => 'missing-out-'.$att->id,
                'category' => 'Tidak Absen Pulang',
                'title' => ($att->user?->name ?? 'Karyawan').' tidak absen pulang',
                'description' => ($att->user?->division ?? '-').' · Tanggal '.$att->work_date->translatedFormat('d M Y'),
                'time_label' => $att->work_date->format('d M Y'),
                'tone' => 'danger',
                'url' => route('admin.dashboard', ['status' => 'missing_clock_out_recent']),
            ];
        }

        return [
            'items' => $items,
            'total' => count($items),
        ];
    }

    /**
     * @return array{items: list<array<string, string>>, total: int}
     */
    private function forEmployee(User $user, CarbonImmutable $now): array
    {
        $items = [];

        $openSession = $this->attendanceService->findActiveOpenSession($user, $now);

        if ($openSession !== null) {
            $shiftEnd = $openSession->shift?->windowBoundsForAttendance(
                $openSession->work_date->toDateString(),
                $openSession->clock_in_at,
                $now->getTimezone()->getName()
            )['end'];
            $readyToClockOut = $shiftEnd === null || $now->greaterThanOrEqualTo($shiftEnd);

            $items[] = [
                'id' => 'emp-open-att-'.$openSession->id.'-'.($readyToClockOut ? 'ready' : 'active'),
                'category' => 'Status Absensi',
                'title' => $readyToClockOut ? 'Waktunya Absen Pulang' : 'Sesi Kerja Sedang Berlangsung',
                'description' => $readyToClockOut
                    ? 'Jam pulang shift Anda sudah tiba. Jangan lupa melakukan Absen Pulang.'
                    : 'Masuk tercatat pukul '.$openSession->clock_in_at?->format('H:i').' WIB (Shift '.($openSession->shift?->name ?? '-').').',
                'time_label' => $openSession->clock_in_at?->format('H:i').' WIB',
                'tone' => $readyToClockOut ? 'accent' : 'info',
                'url' => route('employee.attendance.index'),
            ];
        }

        $recentLeaves = $user->leaveRequests()
            ->where('updated_at', '>=', $now->subDays(14))
            ->latest('updated_at')
            ->limit(3)
            ->get();

        foreach ($recentLeaves as $leave) {
            $tone = match ($leave->status) {
                LeaveStatus::Approved => 'success',
                LeaveStatus::Rejected => 'danger',
                default => 'warning',
            };

            $items[] = [
                'id' => 'emp-leave-'.$leave->id.'-'.$leave->status->value,
                'category' => 'Pengajuan '.$leave->type->label(),
                'title' => $leave->type->label().': '.$leave->status->label(),
                'description' => 'Tanggal '.$leave->start_date->format('d M').' - '.$leave->end_date->format('d M Y'),
                'time_label' => $leave->updated_at?->diffForHumans() ?? 'Baru saja',
                'tone' => $tone,
                'url' => route('employee.leaves.index'),
            ];
        }

        $recentOvertimes = $user->overtimeRequests()
            ->where('updated_at', '>=', $now->subDays(14))
            ->latest('updated_at')
            ->limit(2)
            ->get();

        foreach ($recentOvertimes as $overtime) {
            $tone = match ($overtime->status) {
                OvertimeStatus::Approved => 'success',
                OvertimeStatus::Rejected => 'danger',
                default => 'warning',
            };

            $items[] = [
                'id' => 'emp-overtime-'.$overtime->id.'-'.$overtime->status->value,
                'category' => 'Pengajuan Lembur',
                'title' => 'Lembur '.$overtime->overtime_date->format('d M').': '.$overtime->status->label(),
                'description' => $overtime->formattedTimeRange().' ('.$overtime->formattedDuration().')',
                'time_label' => $overtime->updated_at?->diffForHumans() ?? 'Baru saja',
                'tone' => $tone,
                'url' => route('employee.overtimes.index'),
            ];
        }

        $activePenalties = AttendancePenalty::query()
            ->active()
            ->where('user_id', $user->id)
            ->whereBetween('penalty_date', [
                $now->startOfMonth()->toDateString(),
                $now->endOfMonth()->toDateString(),
            ])
            ->latest('penalty_date')
            ->limit(3)
            ->get();

        foreach ($activePenalties as $penalty) {
            $items[] = [
                'id' => 'emp-penalty-'.$penalty->id,
                'category' => 'Catatan Denda',
                'title' => $penalty->penalty_type->label().' (Rp '.number_format((float) $penalty->amount, 0, ',', '.').')',
                'description' => 'Tanggal '.$penalty->penalty_date->translatedFormat('d M Y'),
                'time_label' => $penalty->penalty_date->format('d M'),
                'tone' => 'danger',
                'url' => route('employee.penalties.index'),
            ];
        }

        return [
            'items' => $items,
            'total' => count($items),
        ];
    }
}
