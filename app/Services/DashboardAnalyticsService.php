<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class DashboardAnalyticsService
{
    /** @var array<string, string> */
    public const PERIODS = [
        '7d' => '7 hari terakhir',
        '30d' => '30 hari terakhir',
        'month' => 'Bulan ini',
        '6m' => '6 bulan terakhir',
        '12m' => '12 bulan terakhir',
    ];

    public function __construct(private BalanceSummaryService $balanceSummary) {}

    /**
     * @return array{
     *     period: string,
     *     period_label: string,
     *     period_start: Carbon,
     *     period_end: Carbon,
     *     summary: array{balance: int, income: int, expense: int, cash_flow: int},
     *     today_expense: int,
     *     chart: array{labels: list<string>, income: list<int>, expense: list<int>, totals: array{income: int, expense: int}},
     *     expense_categories: list<array{name: string, icon: ?string, color: ?string, amount: int, percentage: float}>,
     *     comparison: array<string, array{current: int, previous: int, difference: int, percentage: ?float}>,
     *     transactions: Collection<int, Transaction>
     * }
     */
    public function build(User $user, string $period): array
    {
        if (! array_key_exists($period, self::PERIODS)) {
            throw ValidationException::withMessages(['period' => 'Periode dashboard tidak valid.']);
        }

        $today = Carbon::today();
        $periodEnd = $today->copy();
        $bucket = 'day';

        $periodStart = match ($period) {
            '7d' => $today->copy()->subDays(6),
            '30d' => $today->copy()->subDays(29),
            'month' => $today->copy()->startOfMonth(),
            '6m' => $today->copy()->startOfMonth()->subMonthsNoOverflow(5),
            '12m' => $today->copy()->startOfMonth()->subMonthsNoOverflow(11),
        };

        if (in_array($period, ['6m', '12m'], true)) {
            $bucket = 'month';
        }

        $periodSummary = $this->balanceSummary->summarizeForPeriod($user, $periodStart, $periodEnd);
        $todayExpense = (int) $user->transactions()
            ->where('type', 'expense')
            ->where('transaction_date', '>=', $today->toDateString())
            ->where('transaction_date', '<', $today->copy()->addDay()->toDateString())
            ->sum('amount');
        $chart = $this->cashFlowChart($user, $periodStart, $periodEnd, $bucket);
        $expenseCategories = $this->expenseDistribution($user, $periodStart, $periodEnd);
        $comparison = $this->monthlyComparison($user, $today);
        $transactions = $user->transactions()
            ->with('category')
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return [
            'period' => $period,
            'period_label' => self::PERIODS[$period],
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'summary' => $periodSummary,
            'today_expense' => $todayExpense,
            'chart' => $chart,
            'expense_categories' => $expenseCategories,
            'comparison' => $comparison,
            'transactions' => $transactions,
        ];
    }

    /** @return array{labels: list<string>, income: list<int>, expense: list<int>, totals: array{income: int, expense: int}} */
    private function cashFlowChart(User $user, Carbon $start, Carbon $end, string $bucket): array
    {
        $dateBuckets = [];
        $cursor = $start->copy();

        while ($cursor <= $end) {
            $key = $bucket === 'month' ? $cursor->format('Y-m') : $cursor->toDateString();
            $dateBuckets[$key] = [
                'label' => $cursor->locale('id')->translatedFormat($bucket === 'month' ? 'M y' : 'd M'),
                'income' => 0,
                'expense' => 0,
            ];
            if ($bucket === 'month') {
                $cursor->addMonthNoOverflow();
            } else {
                $cursor->addDay();
            }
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
            $key = $bucket === 'month' ? $date->format('Y-m') : $date->toDateString();
            $dateBuckets[$key][$row->type] = (int) $row->amount_total;
        }

        $income = array_column($dateBuckets, 'income');
        $expense = array_column($dateBuckets, 'expense');

        return [
            'labels' => array_column($dateBuckets, 'label'),
            'income' => $income,
            'expense' => $expense,
            'totals' => ['income' => array_sum($income), 'expense' => array_sum($expense)],
        ];
    }

    /** @return list<array{name: string, icon: ?string, color: ?string, amount: int, percentage: float}> */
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
            ->select('transactions.category_id', 'categories.name', 'categories.icon', 'categories.color')
            ->selectRaw("COALESCE(categories.name, 'Tanpa kategori') AS category_name, SUM(transactions.amount) AS amount_total")
            ->groupBy('transactions.category_id', 'categories.name', 'categories.icon', 'categories.color')
            ->orderByDesc('amount_total')
            ->get();

        $total = (int) $rows->sum('amount_total');

        return $rows->map(fn (object $row): array => [
            'name' => $row->category_name,
            'icon' => $row->icon,
            'color' => $row->color,
            'amount' => (int) $row->amount_total,
            'percentage' => $total > 0 ? round(((int) $row->amount_total / $total) * 100, 1) : 0.0,
        ])->all();
    }

    /** @return array<string, array{current: int, previous: int, difference: int, percentage: ?float}> */
    private function monthlyComparison(User $user, Carbon $today): array
    {
        $currentStart = $today->copy()->startOfMonth();
        $currentEnd = $today->copy();
        $previousStart = $currentStart->copy()->subMonthNoOverflow();
        $previousEnd = $previousStart->copy()->addDays($today->day - 1);

        if ($previousEnd->month !== $previousStart->month) {
            $previousEnd = $previousStart->copy()->endOfMonth();
        }

        $currentEndExclusive = $currentEnd->copy()->addDay()->toDateString();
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
                    $currentStart->toDateString(), $currentEndExclusive,
                    $previousStart->toDateString(), $previousEndExclusive,
                    $currentStart->toDateString(), $currentEndExclusive,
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
}
