<?php

use App\Livewire\DashboardAnalytics;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DashboardAnalyticsService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

it('calculates the balance and selected period totals from the signed-in users transactions', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $user->financialSetting()->update(['opening_balance' => 10000, 'opening_balance_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 90000, 'transaction_date' => '2026-12-09']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 20000, 'transaction_date' => '2026-12-12']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 4000, 'transaction_date' => '2026-12-13']);
    Transaction::factory()->for($otherUser)->create(['type' => 'income', 'amount' => 800000, 'transaction_date' => '2026-12-14']);

    $analytics = app(DashboardAnalyticsService::class)->build($user, 'month');

    expect($analytics['summary']['balance'])->toBe(26000)
        ->and($analytics['summary']['income'])->toBe(110000)
        ->and($analytics['summary']['expense'])->toBe(4000)
        ->and($analytics['summary']['cash_flow'])->toBe(106000);
    Carbon::setTestNow();
});

it('aggregates daily cash flow into chart buckets', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 10000, 'transaction_date' => '2026-12-15']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 5000, 'transaction_date' => '2026-12-15']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 3000, 'transaction_date' => '2026-12-15']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 2000, 'transaction_date' => '2026-12-14']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 70000, 'transaction_date' => '2026-11-30']);

    $chart = app(DashboardAnalyticsService::class)->build($user, 'month')['chart'];

    expect($chart['income'][14])->toBe(15000)
        ->and($chart['expense'][14])->toBe(3000)
        ->and($chart['expense'][13])->toBe(2000)
        ->and($chart['totals'])->toBe(['income' => 15000, 'expense' => 5000]);
    Carbon::setTestNow();
});

it('shows todays expense total for the signed-in user only', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 25000, 'transaction_date' => '2026-12-15']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 15000, 'transaction_date' => '2026-12-15']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 90000, 'transaction_date' => '2026-12-15']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 50000, 'transaction_date' => '2026-12-14']);
    Transaction::factory()->for($otherUser)->create(['type' => 'expense', 'amount' => 700000, 'transaction_date' => '2026-12-15']);

    $analytics = app(DashboardAnalyticsService::class)->build($user, 'month');

    expect($analytics['today_expense'])->toBe(40000);
    Carbon::setTestNow();
});

it('shows zero todays expenses when the user has no expense transactions today', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 5000, 'transaction_date' => '2026-12-14']);

    Livewire::actingAs($user)->test(DashboardAnalytics::class)
        ->assertSee('Pengeluaran hari ini')
        ->assertSee('Rp0');
    Carbon::setTestNow();
});

it('refreshes todays expense total after a transaction is added edited or deleted', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $dashboard = Livewire::actingAs($user)->test(DashboardAnalytics::class);

    $dashboard->assertSee('Rp0');

    $transaction = Transaction::factory()->for($user)->create([
        'type' => 'expense',
        'amount' => 25000,
        'transaction_date' => '2026-12-15',
    ]);
    $dashboard->set('period', '7d')->assertSee('Rp25.000');

    $transaction->update(['amount' => 40000]);
    $dashboard->set('period', 'month')->assertSee('Rp40.000');

    $transaction->delete();
    $dashboard->set('period', '7d')->assertSee('Rp0');
    Carbon::setTestNow();
});

it('includes inactive categories and uncategorized expenses in the distribution', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $activeCategory = $user->categories()->where('type', 'expense')->where('name', 'Makanan')->firstOrFail();
    $inactiveCategory = $user->categories()->where('type', 'expense')->where('name', 'Tagihan')->firstOrFail();
    $inactiveCategory->update(['is_active' => false]);
    Transaction::factory()->for($user)->create(['category_id' => $activeCategory->id, 'type' => 'expense', 'amount' => 30000, 'transaction_date' => '2026-12-12']);
    Transaction::factory()->for($user)->create(['category_id' => $inactiveCategory->id, 'type' => 'expense', 'amount' => 60000, 'transaction_date' => '2026-12-13']);
    Transaction::factory()->for($user)->create(['category_id' => null, 'type' => 'expense', 'amount' => 10000, 'transaction_date' => '2026-12-14']);
    Transaction::factory()->for($otherUser)->create(['type' => 'expense', 'amount' => 500000, 'transaction_date' => '2026-12-14']);

    $distribution = app(DashboardAnalyticsService::class)->build($user, 'month')['expense_categories'];

    expect($distribution)->toHaveCount(3)
        ->and($distribution[0]['name'])->toBe('Tagihan')
        ->and($distribution[0]['amount'])->toBe(60000)
        ->and($distribution[0]['percentage'])->toBe(60.0)
        ->and(collect($distribution)->firstWhere('name', 'Tanpa kategori')['amount'])->toBe(10000);
    Carbon::setTestNow();
});

it('compares income, expense, and net cash flow with the equivalent prior month period', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 100000, 'transaction_date' => '2026-11-05']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 50000, 'transaction_date' => '2026-11-08']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 150000, 'transaction_date' => '2026-12-05']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 40000, 'transaction_date' => '2026-12-08']);

    $comparison = app(DashboardAnalyticsService::class)->build($user, 'month')['comparison'];

    expect($comparison['income'])->toBe(['current' => 150000, 'previous' => 100000, 'difference' => 50000, 'percentage' => 50.0])
        ->and($comparison['expense'])->toBe(['current' => 40000, 'previous' => 50000, 'difference' => -10000, 'percentage' => -20.0])
        ->and($comparison['cash_flow'])->toBe(['current' => 110000, 'previous' => 50000, 'difference' => 60000, 'percentage' => 120.0]);
    Carbon::setTestNow();
});

it('returns empty chart, category, and recent transaction data when the user has no transactions', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();

    $analytics = app(DashboardAnalyticsService::class)->build($user, 'month');

    expect($analytics['summary']['balance'])->toBe(0)
        ->and($analytics['summary']['income'])->toBe(0)
        ->and($analytics['summary']['expense'])->toBe(0)
        ->and($analytics['chart']['totals'])->toBe(['income' => 0, 'expense' => 0])
        ->and($analytics['expense_categories'])->toBe([])
        ->and($analytics['transactions'])->toBeEmpty();
    Carbon::setTestNow();
});

it('does not divide by zero when the previous month has no activity', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 25000, 'transaction_date' => '2026-12-10']);

    $comparison = app(DashboardAnalyticsService::class)->build($user, 'month')['comparison'];

    expect($comparison['income']['previous'])->toBe(0)
        ->and($comparison['income']['difference'])->toBe(25000)
        ->and($comparison['income']['percentage'])->toBeNull();
    Carbon::setTestNow();
});

it('shows recent transactions even when they have no category', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Pengeluaran lama', 'category_id' => null, 'transaction_date' => '2026-12-14']);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Pengeluaran lama')
        ->assertSee('Tanpa kategori');
    Carbon::setTestNow();
});

it('supports every dashboard period and groups longer ranges by month', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $analyticsService = app(DashboardAnalyticsService::class);

    expect(count($analyticsService->build($user, '7d')['chart']['labels']))->toBe(7)
        ->and(count($analyticsService->build($user, '30d')['chart']['labels']))->toBe(30)
        ->and(count($analyticsService->build($user, 'month')['chart']['labels']))->toBe(15)
        ->and(count($analyticsService->build($user, '6m')['chart']['labels']))->toBe(6)
        ->and(count($analyticsService->build($user, '12m')['chart']['labels']))->toBe(12);
    Carbon::setTestNow();
});

it('updates dashboard analytics without a full page request and rejects an invalid period', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 70000, 'transaction_date' => '2026-12-15']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 90000, 'transaction_date' => '2026-12-01']);
    $this->actingAs($user);

    Livewire::test(DashboardAnalytics::class)
        ->assertSee('Rp160.000')
        ->set('period', '7d')
        ->assertSet('period', '7d')
        ->assertSee('Rp70.000')
        ->set('period', 'sql-injection')
        ->assertSet('period', 'month')
        ->assertHasErrors('period');
    Carbon::setTestNow();
});

it('shows only the authenticated users analytics', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Milik saya', 'type' => 'income', 'amount' => 12000, 'transaction_date' => '2026-12-14']);
    Transaction::factory()->for($otherUser)->create(['description' => 'Milik akun lain', 'type' => 'income', 'amount' => 990000, 'transaction_date' => '2026-12-14']);

    Livewire::actingAs($user)->test(DashboardAnalytics::class)
        ->assertSee('Milik saya')
        ->assertSee('Rp12.000')
        ->assertDontSee('Milik akun lain')
        ->assertDontSee('Rp990.000');
    Carbon::setTestNow();
});
