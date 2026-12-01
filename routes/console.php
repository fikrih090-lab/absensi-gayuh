<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('attendance:check-missing-clockout')
    ->timezone(config('app.timezone', 'Asia/Jakarta'))
    ->dailyAt('00:05')
    ->withoutOverlapping();
