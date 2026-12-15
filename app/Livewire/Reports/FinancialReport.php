<?php

namespace App\Livewire\Reports;

use App\Services\FinancialReportService;
use Livewire\Component;
use Livewire\WithPagination;

class FinancialReport extends Component
{
    use WithPagination;

    public string $period = 'this_month';

    public string $startDate = '';

    public string $endDate = '';

    public string $search = '';

    public string $type = 'all';

    public string $categoryId = '';

    public string $sort = 'desc';

    /** @var array<string, mixed> */
    public array $appliedFilters = [];

    protected FinancialReportService $reports;

    public function boot(FinancialReportService $reports): void
    {
        $this->reports = $reports;
    }

    public function applyFilters(FinancialReportService $reports): void
    {
        $this->appliedFilters = $reports->validateFilters(auth()->user(), [
            'period' => $this->period,
            'startDate' => $this->startDate ?: null,
            'endDate' => $this->endDate ?: null,
            'search' => $this->search,
            'type' => $this->type,
            'categoryId' => $this->categoryId !== '' ? $this->categoryId : null,
            'sort' => $this->sort,
        ]);

        $this->resetPage();
    }

    public function sortByDate(FinancialReportService $reports): void
    {
        $this->sort = $this->sort === 'desc' ? 'asc' : 'desc';
        $this->applyFilters($reports);
    }

    public function render(): mixed
    {
        $filters = $this->appliedFilters ?: [
            'period' => 'this_month',
            'startDate' => null,
            'endDate' => null,
            'search' => '',
            'type' => 'all',
            'categoryId' => null,
            'sort' => 'desc',
        ];

        return view('livewire.reports.financial-report', [
            'report' => $this->reports->build(auth()->user(), $filters),
            'periods' => FinancialReportService::PERIODS,
        ]);
    }
}
