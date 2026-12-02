<?php

namespace App\Providers;

use App\Services\AdminBadgeService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AdminBadgeService::class);
    }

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

            $badges = app(AdminBadgeService::class)->get();

            $view->with([
                'pendingLeavesBadge' => $badges['pending'],
                'flaggedBadge' => $badges['flagged'],
                'activePenaltiesBadge' => $badges['active_penalties'],
            ]);
        });
    }
}
