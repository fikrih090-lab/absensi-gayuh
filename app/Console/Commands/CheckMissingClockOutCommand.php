<?php

namespace App\Console\Commands;

use App\Services\MissingClockOutService;
use Illuminate\Console\Command;

class CheckMissingClockOutCommand extends Command
{
    protected $signature = 'attendance:check-missing-clockout';

    protected $description = 'Tandai absensi hari sebelumnya yang belum Clock-Out saat pergantian hari dan catat denda aktif secara idempotent';

    public function handle(MissingClockOutService $missingClockOutService): int
    {
        $summary = $missingClockOutService->process();

        $this->info(sprintf(
            'Pengecekan selesai: diperiksa=%d, ditandai=%d, dilewati_lintas_hari=%d, denda_dicatat=%d.',
            $summary['checked'],
            $summary['marked'],
            $summary['skipped_overnight'],
            $summary['penalties_recorded'],
        ));

        return self::SUCCESS;
    }
}
