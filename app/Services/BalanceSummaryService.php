<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;

class BalanceSummaryService
{
    /** @return array{balance: int, monthly_income: int, monthly_expense: int} */
    public function summarize(User $user): array
    {
        $today = Carbon::today();

        $summary = $this->summarizeForPeriod($user, $today->copy()->startOfMonth(), $today);

        return [
            'balance' => $summary['balance'],
            'monthly_income' => $summary['income'],
            'monthly_expense' => $summary['expense'],
        ];
    }

    /** @return array{balance: int, income: int, expense: int, cash_flow: int} */
    public function summarizeForPeriod(User $user, Carbon $periodStart, Carbon $periodEnd): array
    {
        $setting = $user->financialSetting;
        $openingDate = $setting?->opening_balance_date?->toDateString();
        $openingDateSql = $openingDate === null ? '' : ' AND transaction_date >= ?';
        $periodStartDate = $periodStart->toDateString();
        $periodEndExclusive = $periodEnd->copy()->addDay()->toDateString();
        $bindings = [];

        if ($openingDate !== null) {
            $bindings[] = $openingDate;
        }

        if ($openingDate !== null) {
            $bindings[] = $openingDate;
        }

        $bindings[] = $periodStartDate;
        $bindings[] = $periodEndExclusive;
        $bindings[] = $periodStartDate;
        $bindings[] = $periodEndExclusive;

        $totals = $user->transactions()
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN type = 'income'{$openingDateSql} THEN amount ELSE 0 END), 0) AS balance_income, ".
                "COALESCE(SUM(CASE WHEN type = 'expense'{$openingDateSql} THEN amount ELSE 0 END), 0) AS balance_expense, ".
                "COALESCE(SUM(CASE WHEN type = 'income' AND transaction_date >= ? AND transaction_date < ? THEN amount ELSE 0 END), 0) AS period_income, ".
                "COALESCE(SUM(CASE WHEN type = 'expense' AND transaction_date >= ? AND transaction_date < ? THEN amount ELSE 0 END), 0) AS period_expense",
                $bindings,
            )
            ->first();

        $income = (int) $totals->period_income;
        $expense = (int) $totals->period_expense;

        return [
            'balance' => (int) ($setting?->opening_balance ?? 0) + (int) $totals->balance_income - (int) $totals->balance_expense,
            'income' => $income,
            'expense' => $expense,
            'cash_flow' => $income - $expense,
        ];
    }
}
