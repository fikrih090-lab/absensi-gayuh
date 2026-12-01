<?php

namespace Database\Seeders;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Seeder;

class LeaveRequestSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $hrd = User::query()->where('employee_code', 'HRD-001')->first();
        $andi = User::query()->where('employee_code', 'EMP-001')->first();
        $dewi = User::query()->where('employee_code', 'EMP-002')->first();
        $hendra = User::query()->where('employee_code', 'EMP-004')->first();

        $requests = [];

        if ($andi !== null) {
            $requests[] = [
                'user_id' => $andi->id,
                'start_date' => now()->addDays(5)->toDateString(),
                'end_date' => now()->addDays(6)->toDateString(),
                'type' => LeaveType::Cuti,
                'reason' => 'Keperluan acara keluarga di luar kota.',
                'attachment_path' => null,
                'status' => LeaveStatus::Pending,
                'approved_by' => null,
                'approved_at' => null,
            ];
        }

        if ($hendra !== null) {
            $requests[] = [
                'user_id' => $hendra->id,
                'start_date' => now()->subDays(5)->toDateString(),
                'end_date' => now()->subDays(5)->toDateString(),
                'type' => LeaveType::Sakit,
                'reason' => 'Demam tinggi, istirahat sesuai anjuran dokter.',
                'attachment_path' => null,
                'status' => LeaveStatus::Approved,
                'approved_by' => $hrd?->id,
                'approved_at' => now()->subDays(5)->setTime(9, 15),
            ];
        }

        if ($dewi !== null) {
            $requests[] = [
                'user_id' => $dewi->id,
                'start_date' => now()->subDays(6)->toDateString(),
                'end_date' => now()->subDays(6)->toDateString(),
                'type' => LeaveType::Izin,
                'reason' => 'Urusan administrasi pribadi di pagi hari.',
                'attachment_path' => null,
                'status' => LeaveStatus::Rejected,
                'approved_by' => $hrd?->id,
                'approved_at' => now()->subDays(6)->setTime(8, 30),
            ];
        }

        foreach ($requests as $data) {
            $existing = LeaveRequest::query()
                ->where('user_id', $data['user_id'])
                ->whereDate('start_date', $data['start_date'])
                ->whereDate('end_date', $data['end_date'])
                ->first();

            if ($existing !== null) {
                $existing->update($data);
            } else {
                LeaveRequest::query()->create($data);
            }
        }
    }
}
