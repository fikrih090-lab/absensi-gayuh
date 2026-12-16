<?php

namespace App\Providers;

use App\Services\AdminBadgeService;
use App\Services\NotificationBellService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AdminBadgeService::class);
        $this->app->scoped(NotificationBellService::class);
    }

    public function boot(): void
    {
        View::composer('components.layouts.app', function (BladeView $view): void {
            $user = auth()->user();

            $notifications = app(NotificationBellService::class)->forUser($user);

            if ($user === null || ! $user->isManagement()) {
                $view->with([
                    'pendingLeavesBadge' => 0,
                    'pendingOvertimesBadge' => 0,
                    'flaggedBadge' => 0,
                    'activePenaltiesBadge' => 0,
                    'notificationBellItems' => $notifications['items'],
                    'notificationBellTotal' => $notifications['total'],
                ]);

                return;
            }

            $badges = app(AdminBadgeService::class)->get();

            $view->with([
                'pendingLeavesBadge' => $badges['pending'],
                'pendingOvertimesBadge' => $badges['pending_overtimes'],
                'flaggedBadge' => $badges['flagged'],
                'activePenaltiesBadge' => $badges['active_penalties'],
                'notificationBellItems' => $notifications['items'],
                'notificationBellTotal' => $notifications['total'],
            ]);
        });
    }
}
