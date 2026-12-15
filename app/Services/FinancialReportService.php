<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FinancialReportService
{
    /** @var array<string, string> */
    public const PERIODS = [
        'this_month' => 'Bulan ini',
        'previous_month' => 'Bulan sebelumnya',
        '3_months' => '3 bulan terakhir',
        '6_months' => '6 bulan terakhir',
        'this_year' => 'Tahun ini',
        'previous_year' => 'Tahun sebelumnya',
        'custom' => 'Rentang tanggal',
    ];

    /** @param array<string, mixed> $input
     * @return array{period: string, startDate: ?string, endDate: ?string, search: string, type: string, categoryId: ?int, sort: string}
     */
    public function validateFilters(User $user, array $input): array
    {
        $filters = validator($input, [
            'period' => ['required', Rule::in(array_keys(self::PERIODS))],
            'startDate' => [Rule::requiredIf(($input['period'] ?? null) === 'custom'), 'nullable', 'date'],
            'endDate' => [Rule::requiredIf(($input['period'] ?? null) === 'custom'), 'nullable', 'date', 'after_or_equal:startDate'],
            'search' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::in(['all', 'income', 'expense'])],
            'categoryId' => [
                'nullable',
                'integer',
                Rule::exists(Category::class, 'id')->where(fn (QueryBuilder $query) => $query->where('user_id', $user->id)),
            ],
            'sort' => ['required', Rule::in(['asc', 'desc'])],
        ], [
            'period.in' => 'Periode laporan tidak valid.',
            'startDate.required' => 'Tanggal awal wajib dipilih untuk rentang kustom.',
            'startDate.date' => 'Tanggal awal tidak valid.',
            'endDate.required' => 'Tanggal akhir wajib dipilih untuk rentang kustom.',
            'endDate.date' => 'Tanggal akhir tidak valid.',
            'endDate.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
            'categoryId.exists' => 'Kategori tidak valid.',
        ])->validate();

        return [
            'period' => $filters['period'],
            'startDate' => $filters['period'] === 'custom' ? Carbon::parse($filters['startDate'])->toDateString() : null,
            'endDate' => $filters['period'] === 'custom' ? Carbon::parse($filters['endDate'])->toDateString() : null,
            'search' => trim((string) ($filters['search'] ?? '')),
            'type' => $filters['type'],
            'categoryId' => isset($filters['categoryId']) ? (int) $filters['categoryId'] : null,
            'sort' => $filters['sort'],
        ];
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function build(User $user, array $input): array
    {
        $filters = $this->validateFilters($user, $input);
        [$start, $end, $periodLabel] = $this->periodRange($filters);

        return [
            'filters' => $filters,
            'period_label' => $periodLabel,
            'start' => $start,
            'end' => $end,
            'summary' => $this->summary($user, $start, $end),
            'trend' => $this->trend($user, $start, $end),
            'categories' => $this->expenseDistribution($user, $start, $end),
            'comparison' => $this->comparison($user, $start, $end),
            'transactions' => $this->transactionQuery($user, $start, $end, $filters)->paginate(15),
            'category_options' => $user->categories()->orderBy('type')->orderBy('name')->get(),
        ];
    }

    /** @param array<string, mixed> $input
     * @return array{filters: array{period: string, startDate: ?string, endDate: ?string, search: string, type: string, categoryId: ?int, sort: string}, period_label: string, start: Carbon, end: Carbon, summary: array{income: int, expense: int, cash_flow: int, income_count: int, expense_count: int, transaction_count: int, average_transaction: int}, filename: string}
     */
    public function exportSummary(User $user, array $input): array
    {
        $filters = $this->validateFilters($user, $input);
        [$start, $end, $periodLabel] = $this->periodRange($filters);

        return [
            'filters' => $filters,
            'period_label' => $periodLabel,
            'start' => $start,
            'end' => $end,
            'summary' => $this->summary($user, $start, $end),
            'filename' => 'dompetku-laporan-'.$start->format('Ymd').'-'.$end->format('Ymd'),
        ];
    }

    /** @param array{period: string, startDate: ?string, endDate: ?string, search: string, type: string, categoryId: ?int, sort: string} $filters
     * @return HasMany<Transaction, User>
     */
    public function exportQuery(User $user, array $filters): HasMany
    {
        [$start, $end] = $this->periodRange($filters);

        return $user->transactions()
            ->leftJoin('categories', function (JoinClause $join): void {
                $join->on('categories.id', '=', 'transactions.category_id')
                    ->on('categories.user_id', '=', 'transactions.user_id');
            })
            ->where('transactions.transaction_date', '>=', $start->toDateString())
            ->where('transactions.transaction_date', '<', $end->copy()->addDay()->toDateString())
            ->when($filters['type'] !== 'all', fn (Builder $query) => $query->where('transactions.type', $filters['type']))
            ->when($filters['categoryId'] !== null, fn (Builder $query) => $query->where('transactions.category_id', $filters['categoryId']))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $searchQuery) use ($filters): void {
                    $searchQuery->where('transactions.description', 'like', '%'.$filters['search'].'%')
                        ->orWhere('categories.name', 'like', '%'.$filters['search'].'%');
                });
            })
            ->select([
                'transactions.id',
                'transactions.transaction_date',
                'transactions.description',
                'transactions.type',
                'transactions.amount',
                'categories.name as category_name',
            ])
            ->orderBy('transactions.transaction_date', $filters['sort'])
            ->orderBy('transactions.id', $filters['sort']);
    }

    /** @return array{income: int, expense: int, cash_flow: int, income_count: int, expense_count: int, transaction_count: int, average_transaction: int} */
    private function summary(User $user, Carbon $start, Carbon $end): array
    {
        $values = $user->transactions()
            ->where('transaction_date', '>=', $start->toDateString())
            ->where('transaction_date', '<', $end->copy()->addDay()->toDateString())
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS income_total, ".
                "COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS expense_total, ".
                "COUNT(CASE WHEN type = 'income' THEN 1 END) AS income_count, ".
                "COUNT(CASE WHEN type = 'expense' THEN 1 END) AS expense_count",
            )
            ->first();

        $income = (int) $values->income_total;
        $expense = (int) $values->expense_total;
        $incomeCount = (int) $values->income_count;
        $expenseCount = (int) $values->expense_count;
        $transactionCount = $incomeCount + $expenseCount;

        return [
            'income' => $income,
            'expense' => $expense,
            'cash_flow' => $income - $expense,
            'income_count' => $incomeCount,
            'expense_count' => $expenseCount,
            'transaction_count' => $transactionCount,
            'average_transaction' => $transactionCount === 0 ? 0 : intdiv($income + $expense, $transactionCount),
        ];
    }

    /** @return array{labels: list<string>, income: list<int>, expense: list<int>, cash_flow: list<int>, grouped_by: string} */
    private function trend(User $user, Carbon $start, Carbon $end): array
    {
        $days = (int) $start->diffInDays($end) + 1;
        $groupedBy = $days <= 31 ? 'day' : 'month';
        $buckets = [];
        $cursor = $groupedBy === 'month' ? $start->copy()->startOfMonth() : $start->copy();
        $last = $groupedBy === 'month' ? $end->copy()->startOfMonth() : $end->copy();

        while ($cursor <= $last) {
            $key = $groupedBy === 'month' ? $cursor->format('Y-m') : $cursor->toDateString();
            $buckets[$key] = [
                'label' => $cursor->locale('id')->translatedFormat($groupedBy === 'month' ? 'M Y' : 'd M'),
                'income' => 0,
                'expense' => 0,
            ];
            $groupedBy === 'month' ? $cursor->addMonthNoOverflow() : $cursor->addDay();
        }

        $rows = $user->transactions()
            ->select('transaction_date', 'type')
            ->selectRaw('SUM(amount) AS amount_total')
            ->where('transaction_date', '>=', $start->toDateString())
            ->where('transaction_date', '<', $end->copy()->addDay()->toDateString())
            ->groupBy('transaction_date', 'type')
            ->orderBy('transaction_date')
            ->get();

        foreach ($rows as $row) {
            $date = Carbon::parse($row->transaction_date);
            $key = $groupedBy === 'month' ? $date->format('Y-m') : $date->toDateString();
            $buckets[$key][$row->type] += (int) $row->amount_total;
        }

        $income = array_column($buckets, 'income');
        $expense = array_column($buckets, 'expense');

        return [
            'labels' => array_column($buckets, 'label'),
            'income' => $income,
            'expense' => $expense,
            'cash_flow' => array_map(fn (int $incomeTotal, int $expenseTotal): int => $incomeTotal - $expenseTotal, $income, $expense),
            'grouped_by' => $groupedBy,
        ];
    }

    /** @return list<array{name: string, icon: ?string, amount: int, percentage: float}> */
    private function expenseDistribution(User $user, Carbon $start, Carbon $end): array
    {
        $rows = $user->transactions()
            ->leftJoin('categories', function (JoinClause $join): void {
                $join->on('categories.id', '=', 'transactions.category_id')
                    ->on('categories.user_id', '=', 'transactions.user_id');
            })
            ->where('transactions.type', 'expense')
            ->where('transactions.transaction_date', '>=', $start->toDateString())
            ->where('transactions.transaction_date', '<', $end->copy()->addDay()->toDateString())
            ->select('transactions.category_id', 'categories.name', 'categories.icon')
            ->selectRaw("COALESCE(categories.name, 'Tanpa kategori') AS category_name, SUM(transactions.amount) AS amount_total")
            ->groupBy('transactions.category_id', 'categories.name', 'categories.icon')
            ->orderByDesc('amount_total')
            ->get();

        $total = (int) $rows->sum('amount_total');

        return $rows->map(fn (object $row): array => [
            'name' => $row->category_name,
            'icon' => $row->icon,
            'amount' => (int) $row->amount_total,
            'percentage' => $total > 0 ? round(((int) $row->amount_total / $total) * 100, 1) : 0.0,
        ])->all();
    }

    /** @return array<string, array{current: int, previous: int, difference: int, percentage: ?float}> */
    private function comparison(User $user, Carbon $start, Carbon $end): array
    {
        $length = (int) $start->diffInDays($end) + 1;
        $previousEnd = $start->copy()->subDay();
        $previousStart = $previousEnd->copy()->subDays($length - 1);
        $currentEndExclusive = $end->copy()->addDay()->toDateString();
        $previousEndExclusive = $previousEnd->copy()->addDay()->toDateString();

        $values = $user->transactions()
            ->where('transaction_date', '>=', $previousStart->toDateString())
            ->where('transaction_date', '<', $currentEndExclusive)
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN type = 'income' AND transaction_date >= ? AND transaction_date < ? THEN amount ELSE 0 END), 0) AS current_income, ".
                "COALESCE(SUM(CASE WHEN type = 'income' AND transaction_date >= ? AND transaction_date < ? THEN amount ELSE 0 END), 0) AS previous_income, ".
                "COALESCE(SUM(CASE WHEN type = 'expense' AND transaction_date >= ? AND transaction_date < ? THEN amount ELSE 0 END), 0) AS current_expense, ".
                "COALESCE(SUM(CASE WHEN type = 'expense' AND transaction_date >= ? AND transaction_date < ? THEN amount ELSE 0 END), 0) AS previous_expense",
                [
                    $start->toDateString(), $currentEndExclusive,
                    $previousStart->toDateString(), $previousEndExclusive,
                    $start->toDateString(), $currentEndExclusive,
                    $previousStart->toDateString(), $previousEndExclusive,
                ],
            )
            ->first();

        $currentIncome = (int) $values->current_income;
        $previousIncome = (int) $values->previous_income;
        $currentExpense = (int) $values->current_expense;
        $previousExpense = (int) $values->previous_expense;

        return [
            'income' => $this->comparisonValues($currentIncome, $previousIncome),
            'expense' => $this->comparisonValues($currentExpense, $previousExpense),
            'cash_flow' => $this->comparisonValues($currentIncome - $currentExpense, $previousIncome - $previousExpense),
        ];
    }

    /** @return array{current: int, previous: int, difference: int, percentage: ?float} */
    private function comparisonValues(int $current, int $previous): array
    {
        return [
            'current' => $current,
            'previous' => $previous,
            'difference' => $current - $previous,
            'percentage' => $previous === 0 ? null : round((($current - $previous) / abs($previous)) * 100, 1),
        ];
    }

    /** @param array{period: string, startDate: ?string, endDate: ?string, search: string, type: string, categoryId: ?int, sort: string} $filters
     * @return HasMany<Transaction, User>
     */
    private function transactionQuery(User $user, Carbon $start, Carbon $end, array $filters): HasMany
    {
        return $user->transactions()
            ->with('category')
            ->where('transaction_date', '>=', $start->toDateString())
            ->where('transaction_date', '<', $end->copy()->addDay()->toDateString())
            ->when($filters['type'] !== 'all', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($filters['categoryId'] !== null, fn (Builder $query) => $query->where('category_id', $filters['categoryId']))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $searchQuery) use ($filters): void {
                    $searchQuery->where('description', 'like', '%'.$filters['search'].'%')
                        ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery->where('name', 'like', '%'.$filters['search'].'%'));
                });
            })
            ->orderBy('transaction_date', $filters['sort'])
            ->orderBy('id', $filters['sort']);
    }

    /** @param array{period: string, startDate: ?string, endDate: ?string, search: string, type: string, categoryId: ?int, sort: string} $filters
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function periodRange(array $filters): array
    {
        $today = Carbon::today();

        return match ($filters['period']) {
            'this_month' => [$today->copy()->startOfMonth(), $today->copy(), self::PERIODS['this_month']],
            'previous_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth(), self::PERIODS['previous_month']],
            '3_months' => [$today->copy()->startOfMonth()->subMonthsNoOverflow(2), $today->copy(), self::PERIODS['3_months']],
            '6_months' => [$today->copy()->startOfMonth()->subMonthsNoOverflow(5), $today->copy(), self::PERIODS['6_months']],
            'this_year' => [$today->copy()->startOfYear(), $today->copy(), self::PERIODS['this_year']],
            'previous_year' => [$today->copy()->subYear()->startOfYear(), $today->copy()->subYear()->endOfYear(), self::PERIODS['previous_year']],
            'custom' => [Carbon::parse($filters['startDate']), Carbon::parse($filters['endDate']), 'Rentang kustom'],
            default => throw ValidationException::withMessages(['period' => 'Periode laporan tidak valid.']),
        };
    }
}
