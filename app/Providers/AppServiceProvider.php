<?php

namespace App\Providers;

use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\LeaveRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        View::composer('components.layouts.app', function (BladeView $view): void {
            $user = auth()->user();

            if ($user === null || ! $user->isManagement()) {
                $view->with([
                    'pendingLeavesBadge' => 0,
                    'flaggedBadge' => 0,
                    'activePenaltiesBadge' => 0,
                ]);

                return;
            }

            $badges = Cache::remember('admin.nav.badges', 30, function (): array {
                $now = now();

                return [
                    'pending' => LeaveRequest::query()->pending()->count(),
                    'flagged' => Attendance::query()
                        ->flagged()
                        ->where('work_date', '>=', $now->copy()->subDays(7)->toDateString())
                        ->count(),
                    'missing_clock_out' => Attendance::query()
                        ->missingClockOut()
                        ->where('work_date', '>=', $now->copy()->subDays(30)->toDateString())
                        ->count(),
                    'active_penalties' => AttendancePenalty::query()
                        ->active()
                        ->whereBetween('penalty_date', [
                            $now->copy()->startOfMonth()->toDateString(),
                            $now->copy()->endOfMonth()->toDateString(),
                        ])
                        ->count(),
                ];
            });

            $view->with([
                'pendingLeavesBadge' => $badges['pending'],
                'flaggedBadge' => $badges['flagged'],
                'activePenaltiesBadge' => $badges['active_penalties'] ?? 0,
            ]);
        });
    }
}
