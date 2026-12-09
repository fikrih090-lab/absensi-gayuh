<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Attendance;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class LeaveRequestService
{
    public function __construct(
        private readonly LeaveBalanceService $leaveBalanceService,
    ) {}

    /**
     * @param  array{type: string, start_date: string, end_date: string, reason: string}  $data
     *
     * @throws ValidationException
     */
    public function submit(User $user, array $data, ?UploadedFile $attachment = null): LeaveRequest
    {
        $startCarbon = CarbonImmutable::parse($data['start_date'])->startOfDay();
        $endCarbon = CarbonImmutable::parse($data['end_date'])->startOfDay();
        $startDate = $startCarbon->toDateString();
        $endDate = $endCarbon->toDateString();
        $totalDays = (int) $startCarbon->diffInDays($endCarbon) + 1;

        if ($data['type'] === LeaveType::Cuti->value) {
            if (! $user->canRequestAnnualLeave()) {
                throw ValidationException::withMessages([
                    'type' => 'Role Karyawan Magang/PKL tidak memiliki hak pengajuan Cuti.',
                ]);
            }

            $balance = $this->leaveBalanceService->getOrCreateForUser($user, (int) $startCarbon->year);

            if ($totalDays > $balance->remaining_days) {
                throw ValidationException::withMessages([
                    'end_date' => "Sisa kuota cuti tahunan Anda tahun {$balance->year} tinggal {$balance->remaining_days} hari, tidak mencukupi untuk pengajuan {$totalDays} hari.",
                ]);
            }
        }

        $hasOverlap = $user->leaveRequests()
            ->whereIn('status', [LeaveStatus::Pending, LeaveStatus::Approved])
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->exists();

        if ($hasOverlap) {
            throw ValidationException::withMessages([
                'start_date' => 'Anda sudah memiliki pengajuan izin atau cuti pada rentang tanggal tersebut.',
            ]);
        }

        $attachmentPath = null;
        if ($attachment !== null) {
            $moment = now();
            $directory = sprintf('lampiran/%s/%s', $moment->format('Y'), $moment->format('m'));
            $extension = strtolower($attachment->getClientOriginalExtension() ?: $attachment->extension() ?: 'bin');
            $filename = Str::uuid()->toString().'.'.$extension;
            $attachmentPath = Storage::disk('local')->putFileAs($directory, $attachment, $filename);

            if ($attachmentPath === false) {
                throw ValidationException::withMessages([
                    'attachment' => 'Gagal menyimpan berkas lampiran. Coba kembali.',
                ]);
            }
        }

        try {
            $leaveRequest = LeaveRequest::query()->create([
                'user_id' => $user->id,
                'type' => $data['type'],
                'start_date' => $startDate,
                'end_date' => $endDate,
                'total_days' => $totalDays,
                'reason' => trim($data['reason']),
                'attachment_path' => $attachmentPath,
                'status' => LeaveStatus::Pending,
            ]);

            Cache::forget('admin.nav.badges');
            NotificationBellService::flushCache();

            return $leaveRequest;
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
    public function approve(LeaveRequest $leaveRequest, User $approver): LeaveRequest
    {
        $result = DB::transaction(function () use ($leaveRequest, $approver): LeaveRequest {
            $locked = LeaveRequest::query()->whereKey($leaveRequest->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== LeaveStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => 'Pengajuan ini sudah diproses sebelumnya.',
                ]);
            }

            $employee = $locked->user()->with('defaultOffice')->firstOrFail();
            $leaveDays = $locked->totalDays();

            if ($locked->type === LeaveType::Cuti) {
                $balanceYear = (int) $locked->start_date->year;
                $balance = $this->leaveBalanceService->getOrCreateForUser($employee, $balanceYear);
                $lockedBalance = LeaveBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();

                if ($leaveDays > $lockedBalance->remaining_days) {
                    throw ValidationException::withMessages([
                        'status' => "Sisa kuota cuti {$employee->name} ({$lockedBalance->remaining_days} hari) tidak mencukupi untuk menyetujui {$leaveDays} hari.",
                    ]);
                }

                $lockedBalance->update([
                    'used_days' => $lockedBalance->used_days + $leaveDays,
                    'remaining_days' => $lockedBalance->remaining_days - $leaveDays,
                ]);
            }

            $locked->update([
                'total_days' => $leaveDays,
                'status' => LeaveStatus::Approved,
                'approved_by' => $approver->id,
                'approved_at' => now(),
            ]);

            $fallbackShift = Shift::query()->where('name', 'Reguler')->first()
                ?? Shift::query()->orderBy('id')->first();
            $rotationalFallbackShift = $employee->hasDynamicShiftRotation()
                ? Shift::query()->where('name', 'Pagi')->first() ?? $fallbackShift
                : $fallbackShift;

            $period = CarbonPeriod::create(
                $locked->start_date->startOfDay(),
                $locked->end_date->startOfDay()
            );

            $dates = collect($period)->map(fn ($date): string => $date->toDateString())->all();

            $existingAttendances = Attendance::query()
                ->where('user_id', $employee->id)
                ->whereIn('work_date', $dates)
                ->get()
                ->keyBy(fn (Attendance $att): string => $att->work_date->toDateString());

            $scheduledShifts = $employee->shiftSchedules()
                ->whereIn('work_date', $dates)
                ->get(['work_date', 'shift_id'])
                ->mapWithKeys(fn ($schedule): array => [$schedule->work_date->toDateString() => $schedule->shift_id]);

            foreach ($dates as $workDate) {
                $existing = $existingAttendances->get($workDate);

                if ($existing !== null) {
                    if ($existing->clock_in_at === null) {
                        $existing->update([
                            'status' => AttendanceStatus::Absent,
                            'late_minutes' => 0,
                        ]);
                    }

                    continue;
                }

                Attendance::query()->create([
                    'user_id' => $employee->id,
                    'office_id' => $employee->default_office_id,
                    'shift_id' => $scheduledShifts->get($workDate) ?? $rotationalFallbackShift?->id,
                    'work_date' => $workDate,
                    'clock_in_at' => null,
                    'clock_out_at' => null,
                    'late_minutes' => 0,
                    'status' => AttendanceStatus::Absent,
                    'is_flagged' => false,
                ]);
            }

            return $locked->fresh(['user', 'approver']);
        });

        Cache::forget('admin.nav.badges');
        NotificationBellService::flushCache();

        return $result;
    }

    /**
     * @throws ValidationException
     */
    public function reject(LeaveRequest $leaveRequest, User $approver): LeaveRequest
    {
        $result = DB::transaction(function () use ($leaveRequest, $approver): LeaveRequest {
            $locked = LeaveRequest::query()->whereKey($leaveRequest->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== LeaveStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => 'Pengajuan ini sudah diproses sebelumnya.',
                ]);
            }

            $locked->update([
                'status' => LeaveStatus::Rejected,
                'approved_by' => $approver->id,
                'approved_at' => now(),
            ]);

            return $locked->fresh(['user', 'approver']);
        });

        Cache::forget('admin.nav.badges');
        NotificationBellService::flushCache();

        return $result;
    }
}
