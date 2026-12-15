<?php

namespace App\Livewire\History;

use App\Services\TransactionHistoryService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class TransactionHistory extends Component
{
    use WithPagination;

    public string $dateRange = 'last_30_days';

    public string $startDate = '';

    public string $endDate = '';

    public string $type = 'all';

    public string $categoryId = '';

    public string $search = '';

    public string $sort = 'date_desc';

    public string $perPage = '10';

    public ?int $deletingId = null;

    public string $statusMessage = '';

    /** @var array<string, mixed> */
    #[Locked]
    public array $appliedFilters = [];

    protected TransactionHistoryService $history;

    public function boot(TransactionHistoryService $history): void
    {
        $this->history = $history;
    }

    public function mount(): void
    {
        $defaults = $this->history->defaultFilters(auth()->user());
        $this->perPage = (string) $defaults['perPage'];
        $this->appliedFilters = $this->history->validateFilters(auth()->user(), $this->filterInput());
    }

    public function updatedType(): void
    {
        $this->categoryId = '';
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['dateRange', 'startDate', 'endDate', 'type', 'categoryId', 'search', 'sort', 'perPage'], true)) {
            $this->resetPage();
        }
    }

    public function applyFilters(): void
    {
        $this->appliedFilters = $this->history->validateFilters(auth()->user(), $this->filterInput());
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $defaults = $this->history->defaultFilters(auth()->user());
        $this->dateRange = $defaults['dateRange'];
        $this->startDate = '';
        $this->endDate = '';
        $this->type = $defaults['type'];
        $this->categoryId = '';
        $this->search = '';
        $this->sort = $defaults['sort'];
        $this->perPage = (string) $defaults['perPage'];
        $this->appliedFilters = $this->history->validateFilters(auth()->user(), $this->filterInput());
        $this->resetValidation();
        $this->resetPage();
    }

    public function confirmDelete(int $id): void
    {
        $transaction = auth()->user()->transactions()->findOrFail($id);
        Gate::authorize('delete', $transaction);
        $this->deletingId = $transaction->id;
    }

    public function delete(): void
    {
        abort_if($this->deletingId === null, 404);

        $transaction = auth()->user()->transactions()->findOrFail($this->deletingId);
        Gate::authorize('delete', $transaction);
        $transaction->delete();
        $this->deletingId = null;
        $this->statusMessage = 'Transaksi berhasil dihapus.';
        $this->resetPage();
    }

    public function render(): mixed
    {
        return view('livewire.history.transaction-history', [
            'history' => $this->history->build(auth()->user(), $this->appliedFilters),
            'categoryOptions' => $this->history->categoriesForType(auth()->user(), $this->type),
            'dateRanges' => TransactionHistoryService::DATE_RANGES,
        ]);
    }

    /** @return array<string, mixed> */
    private function filterInput(): array
    {
        return [
            'dateRange' => $this->dateRange,
            'startDate' => $this->startDate !== '' ? $this->startDate : null,
            'endDate' => $this->endDate !== '' ? $this->endDate : null,
            'type' => $this->type,
            'categoryId' => $this->categoryId !== '' ? $this->categoryId : null,
            'search' => $this->search,
            'sort' => $this->sort,
            'perPage' => $this->perPage,
        ];
    }
}
