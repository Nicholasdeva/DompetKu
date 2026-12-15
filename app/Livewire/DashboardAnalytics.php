<?php

namespace App\Livewire;

use App\Services\DashboardAnalyticsService;
use Livewire\Component;

class DashboardAnalytics extends Component
{
    public string $period = 'month';

    protected DashboardAnalyticsService $analyticsService;

    public function boot(DashboardAnalyticsService $analyticsService): void
    {
        $this->analyticsService = $analyticsService;
    }

    public function updatedPeriod(mixed $value): void
    {
        if (! is_string($value) || ! array_key_exists($value, DashboardAnalyticsService::PERIODS)) {
            $this->period = 'month';
            $this->addError('period', 'Pilihan periode tidak valid.');

            return;
        }

        $this->resetValidation('period');
    }

    public function render(): mixed
    {
        return view('livewire.dashboard-analytics', [
            'user' => auth()->user(),
            'analytics' => $this->analyticsService->build(auth()->user(), $this->period),
            'periods' => DashboardAnalyticsService::PERIODS,
        ]);
    }
}
