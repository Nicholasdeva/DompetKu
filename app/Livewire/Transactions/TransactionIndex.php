<?php

namespace App\Livewire\Transactions;

use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class TransactionIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $filterType = '';

    public string $fromDate = '';

    public string $toDate = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $type = 'expense';

    public string $amount = '';

    public ?int $categoryId = null;

    public string $transactionDate = '';

    public string $description = '';

    public ?int $deletingId = null;

    public string $statusMessage = '';

    public function mount(): void
    {
        $this->transactionDate = now()->toDateString();

        if (request()->query->has('edit')) {
            $this->edit(request()->integer('edit'));
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterType(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->categoryId = null;
    }

    public function updatedFromDate(): void
    {
        $this->resetPage();
    }

    public function updatedToDate(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->resetEditor();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $transaction = auth()->user()->transactions()->findOrFail($id);
        Gate::authorize('update', $transaction);

        $this->editingId = $transaction->id;
        $this->type = $transaction->type;
        $this->amount = (string) $transaction->amount;
        $this->categoryId = $transaction->category_id;
        $this->transactionDate = $transaction->transaction_date->toDateString();
        $this->description = $transaction->description ?? '';
        $this->showForm = true;
        $this->resetValidation();
    }

    public function save(): void
    {
        $existingTransaction = $this->editingId === null
            ? null
            : auth()->user()->transactions()->findOrFail($this->editingId);

        if ($existingTransaction !== null) {
            Gate::authorize('update', $existingTransaction);
        }

        $existingCategoryId = $existingTransaction?->category_id;

        $validated = $this->validate([
            'type' => ['required', Rule::in(['income', 'expense'])],
            'amount' => ['required', 'integer', 'min:1'],
            'categoryId' => [
                'nullable',
                Rule::exists(Category::class, 'id')->where(function (QueryBuilder $query) use ($existingCategoryId): void {
                    $query->where('user_id', auth()->id())
                        ->where('type', $this->type)
                        ->where(function (QueryBuilder $categoryQuery) use ($existingCategoryId): void {
                            $categoryQuery->where('is_active', true);

                            if ($existingCategoryId !== null) {
                                $categoryQuery->orWhere('id', $existingCategoryId);
                            }
                        });
                }),
            ],
            'transactionDate' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:5000'],
        ], [
            'amount.required' => 'Nominal wajib diisi.',
            'amount.integer' => 'Nominal harus berupa angka bulat.',
            'amount.min' => 'Nominal harus lebih besar dari nol.',
            'transactionDate.required' => 'Tanggal transaksi wajib diisi.',
            'transactionDate.date' => 'Tanggal transaksi tidak valid.',
        ]);

        $attributes = [
            'category_id' => $validated['categoryId'],
            'type' => $validated['type'],
            'amount' => (int) $validated['amount'],
            'description' => $validated['description'] ?: null,
            'transaction_date' => $validated['transactionDate'],
        ];

        if ($this->editingId !== null) {
            $existingTransaction->update($attributes);
            $this->statusMessage = 'Transaksi berhasil diperbarui.';
        } else {
            auth()->user()->transactions()->create($attributes);
            $this->statusMessage = 'Transaksi berhasil ditambahkan.';
        }

        $this->showForm = false;
        $this->resetEditor();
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

    public function cancel(): void
    {
        $this->showForm = false;
        $this->resetEditor();
    }

    protected function transactions(): HasMany
    {
        return auth()->user()->transactions()
            ->with('category')
            ->when($this->search !== '', fn (Builder $query) => $query->where('description', 'like', '%'.$this->search.'%'))
            ->when($this->filterType !== '', fn (Builder $query) => $query->where('type', $this->filterType))
            ->when($this->fromDate !== '', fn (Builder $query) => $query->whereDate('transaction_date', '>=', $this->fromDate))
            ->when($this->toDate !== '', fn (Builder $query) => $query->whereDate('transaction_date', '<=', $this->toDate))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id');
    }

    public function render(): mixed
    {
        $existingCategoryId = $this->editingId === null
            ? null
            : auth()->user()->transactions()->whereKey($this->editingId)->value('category_id');

        return view('livewire.transactions.transaction-index', [
            'transactions' => $this->transactions()->paginate(10),
            'categories' => Category::query()
                ->where('user_id', auth()->id())
                ->where('type', $this->type)
                ->where(function (Builder $query) use ($existingCategoryId): void {
                    $query->where('is_active', true);

                    if ($existingCategoryId !== null) {
                        $query->orWhere('id', $existingCategoryId);
                    }
                })
                ->orderBy('name')
                ->get(),
        ]);
    }

    private function resetEditor(): void
    {
        $this->editingId = null;
        $this->type = 'expense';
        $this->amount = '';
        $this->categoryId = null;
        $this->transactionDate = now()->toDateString();
        $this->description = '';
        $this->resetValidation();
    }
}
