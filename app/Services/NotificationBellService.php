<?php

namespace App\Services;

use App\Enums\LeaveStatus;
use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;

class NotificationBellService
{
    /**
     * Build role-appropriate notification items for the topbar bell dropdown.
     *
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

        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = CarbonImmutable::now($timezone);

        if ($user->isManagement()) {
            return $this->forManagement($user, $now);
        }

        return $this->forEmployee($user, $now);
    }

    /**
     * @return array{items: list<array<string, string>>, total: int}
     */
    private function forManagement(User $user, CarbonImmutable $now): array
    {
        $items = [];

        if ($user->isHrd()) {
            $openSelf = $user->attendances()
                ->with('shift:id,name,start_time,end_time,is_overnight')
                ->openWithinHours(AttendanceService::OVERNIGHT_WINDOW_HOURS, $now)
                ->first();

            if ($openSelf !== null) {
                $shiftEnd = $openSelf->shift?->windowBoundsForWorkDate(
                    $openSelf->work_date->toDateString(),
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
            ->with('user:id,name,division')
            ->missingClockOut()
            ->where('work_date', '>=', $now->subDays(30)->toDateString())
            ->latest('work_date')
            ->limit(3)
            ->get();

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

        $openSession = $user->attendances()
            ->with('shift:id,name,start_time,end_time,is_overnight')
            ->openWithinHours(AttendanceService::OVERNIGHT_WINDOW_HOURS, $now)
            ->first();

        if ($openSession !== null) {
            $shiftEnd = $openSession->shift?->windowBoundsForWorkDate(
                $openSession->work_date->toDateString(),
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
