<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransactionHistoryService
{
    /** @var array<string, string> */
    public const DATE_RANGES = [
        'today' => 'Hari ini',
        'last_7_days' => '7 hari terakhir',
        'last_30_days' => '30 hari terakhir',
        'this_month' => 'Bulan ini',
        'last_month' => 'Bulan lalu',
        'custom' => 'Rentang kustom',
    ];

    /** @var array<string, string> */
    private const SORTS = [
        'date_desc' => 'Tanggal terbaru',
        'date_asc' => 'Tanggal terlama',
        'amount_desc' => 'Nominal terbesar',
        'amount_asc' => 'Nominal terkecil',
    ];

    /** @return array{dateRange: string, startDate: ?string, endDate: ?string, type: string, categoryId: ?int, search: string, sort: string, perPage: int} */
    public function defaultFilters(User $user): array
    {
        $pageSize = (int) ($user->financialSetting?->history_page_size ?? 10);

        return [
            'dateRange' => 'last_30_days',
            'startDate' => null,
            'endDate' => null,
            'type' => 'all',
            'categoryId' => null,
            'search' => '',
            'sort' => 'date_desc',
            'perPage' => in_array($pageSize, [10, 25, 50], true) ? $pageSize : 10,
        ];
    }

    /** @return Collection<int, Category> */
    public function categoriesForType(User $user, string $type): Collection
    {
        $types = in_array($type, ['income', 'expense'], true) ? [$type] : ['income', 'expense'];

        return $user->categories()->whereIn('type', $types)->orderBy('type')->orderBy('name')->get();
    }

    /** @param array<string, mixed> $input
     * @return array{dateRange: string, startDate: ?string, endDate: ?string, type: string, categoryId: ?int, search: string, sort: string, perPage: int}
     */
    public function validateFilters(User $user, array $input): array
    {
        $type = $input['type'] ?? 'all';
        $filters = validator($input, [
            'dateRange' => ['required', Rule::in(array_keys(self::DATE_RANGES))],
            'startDate' => [Rule::requiredIf(($input['dateRange'] ?? null) === 'custom'), 'nullable', 'date'],
            'endDate' => [Rule::requiredIf(($input['dateRange'] ?? null) === 'custom'), 'nullable', 'date', 'after_or_equal:startDate'],
            'type' => ['required', Rule::in(['all', 'income', 'expense'])],
            'categoryId' => [
                'nullable',
                'integer',
                Rule::exists(Category::class, 'id')->where(function (QueryBuilder $query) use ($user, $type): void {
                    $query->where('user_id', $user->id);

                    if (in_array($type, ['income', 'expense'], true)) {
                        $query->where('type', $type);
                    }
                }),
            ],
            'search' => ['nullable', 'string', 'max:120'],
            'sort' => ['required', Rule::in(array_keys(self::SORTS))],
            'perPage' => ['required', 'integer', Rule::in([10, 25, 50])],
        ], [
            'dateRange.in' => 'Rentang tanggal tidak valid.',
            'startDate.required' => 'Tanggal awal wajib diisi.',
            'startDate.date' => 'Tanggal awal tidak valid.',
            'endDate.required' => 'Tanggal akhir wajib diisi.',
            'endDate.date' => 'Tanggal akhir tidak valid.',
            'endDate.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
            'type.in' => 'Jenis transaksi tidak valid.',
            'categoryId.exists' => 'Kategori tidak valid atau tidak sesuai jenis transaksi.',
            'search.max' => 'Pencarian maksimal 120 karakter.',
            'sort.in' => 'Pengurutan tidak valid.',
            'perPage.in' => 'Jumlah data per halaman tidak valid.',
        ])->validate();

        return [
            'dateRange' => $filters['dateRange'],
            'startDate' => $filters['dateRange'] === 'custom' ? Carbon::parse($filters['startDate'])->toDateString() : null,
            'endDate' => $filters['dateRange'] === 'custom' ? Carbon::parse($filters['endDate'])->toDateString() : null,
            'type' => $filters['type'],
            'categoryId' => isset($filters['categoryId']) ? (int) $filters['categoryId'] : null,
            'search' => trim((string) ($filters['search'] ?? '')),
            'sort' => $filters['sort'],
            'perPage' => (int) $filters['perPage'],
        ];
    }

    /** @param array{dateRange: string, startDate: ?string, endDate: ?string, type: string, categoryId: ?int, search: string, sort: string, perPage: int} $filters
     * @return array{filters: array{dateRange: string, startDate: ?string, endDate: ?string, type: string, categoryId: ?int, search: string, sort: string, perPage: int}, start: Carbon, end: Carbon, summary: array{income: int, expense: int, cash_flow: int, transaction_count: int}, transactions: LengthAwarePaginator<Transaction>, categories: Collection<int, Category>, active_filter_count: int, has_transactions: bool}
     */
    public function build(User $user, array $filters): array
    {
        $filters = $this->validateFilters($user, $filters);
        [$start, $end] = $this->dateRange($filters);
        $filteredTransactions = $this->filteredTransactions($user, $filters, $start, $end);
        $totals = (clone $filteredTransactions)
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS income_total, ".
                "COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS expense_total, ".
                'COUNT(*) AS transaction_count',
            )
            ->first();
        $income = (int) $totals->income_total;
        $expense = (int) $totals->expense_total;
        $sortColumns = [
            'date_desc' => ['transaction_date', 'desc'],
            'date_asc' => ['transaction_date', 'asc'],
            'amount_desc' => ['amount', 'desc'],
            'amount_asc' => ['amount', 'asc'],
        ];
        [$sortColumn, $sortDirection] = $sortColumns[$filters['sort']];
        $transactions = (clone $filteredTransactions)
            ->with('category')
            ->orderBy($sortColumn, $sortDirection)
            ->orderBy('id', $sortDirection)
            ->paginate($filters['perPage']);
        $activeFilterCount = (int) ($filters['dateRange'] !== 'last_30_days')
            + (int) ($filters['type'] !== 'all')
            + (int) ($filters['categoryId'] !== null)
            + (int) ($filters['search'] !== '')
            + (int) ($filters['sort'] !== 'date_desc')
            + (int) ($filters['perPage'] !== 10);

        return [
            'filters' => $filters,
            'start' => $start,
            'end' => $end,
            'summary' => [
                'income' => $income,
                'expense' => $expense,
                'cash_flow' => $income - $expense,
                'transaction_count' => (int) $totals->transaction_count,
            ],
            'transactions' => $transactions,
            'categories' => $this->categoriesForType($user, $filters['type']),
            'active_filter_count' => $activeFilterCount,
            'has_transactions' => $user->transactions()->exists(),
        ];
    }

    /** @param array{dateRange: string, startDate: ?string, endDate: ?string, type: string, categoryId: ?int, search: string, sort: string, perPage: int} $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    private function dateRange(array $filters): array
    {
        $today = Carbon::today();

        return match ($filters['dateRange']) {
            'today' => [$today->copy(), $today->copy()],
            'last_7_days' => [$today->copy()->subDays(6), $today->copy()],
            'last_30_days' => [$today->copy()->subDays(29), $today->copy()],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'custom' => [Carbon::parse($filters['startDate']), Carbon::parse($filters['endDate'])],
            default => throw ValidationException::withMessages(['dateRange' => 'Rentang tanggal tidak valid.']),
        };
    }

    /** @param array{dateRange: string, startDate: ?string, endDate: ?string, type: string, categoryId: ?int, search: string, sort: string, perPage: int} $filters */
    private function filteredTransactions(User $user, array $filters, Carbon $start, Carbon $end): HasMany
    {
        return $user->transactions()
            ->where('transaction_date', '>=', $start->toDateString())
            ->where('transaction_date', '<', $end->copy()->addDay()->toDateString())
            ->when($filters['type'] !== 'all', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($filters['categoryId'] !== null, fn (Builder $query) => $query->where('category_id', $filters['categoryId']))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where('description', 'like', '%'.$filters['search'].'%'));
    }
}
