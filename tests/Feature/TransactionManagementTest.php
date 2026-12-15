<?php

use App\Livewire\Transactions\TransactionIndex;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BalanceSummaryService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

it('creates an income transaction for the authenticated user', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(TransactionIndex::class)
        ->set('type', 'income')
        ->set('amount', '1500000')
        ->set('transactionDate', '2026-12-10')
        ->set('description', 'Gaji bulanan')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('transactions', [
        'user_id' => $user->id,
        'type' => 'income',
        'amount' => 1500000,
        'description' => 'Gaji bulanan',
    ]);
    expect(Transaction::whereBelongsTo($user)->firstOrFail()->transaction_date->toDateString())->toBe('2026-12-10');
});

it('creates an expense transaction for the authenticated user', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(TransactionIndex::class)
        ->set('type', 'expense')
        ->set('amount', '25000')
        ->set('transactionDate', '2026-12-10')
        ->set('description', 'Makan siang')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('transactions', ['user_id' => $user->id, 'type' => 'expense', 'amount' => 25000]);
});

it('rejects zero, negative, and non-integer transaction amounts', function (string $amount): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(TransactionIndex::class)
        ->set('amount', $amount)
        ->set('transactionDate', '2026-12-10')
        ->call('save')
        ->assertHasErrors('amount');

    $this->assertDatabaseCount('transactions', 0);
})->with([
    'zero' => '0',
    'negative' => '-150',
    'not numeric' => 'abc',
    'decimal' => '1.5',
]);

it('requires a valid transaction date', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(TransactionIndex::class)
        ->set('amount', '5000')
        ->set('transactionDate', 'not-a-date')
        ->call('save')
        ->assertHasErrors('transactionDate');
});

it('edits a transaction owned by the authenticated user', function (): void {
    $user = User::factory()->create();
    $transaction = Transaction::factory()->for($user)->create(['description' => 'Versi lama', 'amount' => 10000]);
    $this->actingAs($user);

    Livewire::test(TransactionIndex::class)
        ->call('edit', $transaction->id)
        ->set('type', 'income')
        ->set('amount', '30000')
        ->set('transactionDate', '2026-12-11')
        ->set('description', 'Versi baru')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'user_id' => $user->id, 'type' => 'income', 'amount' => 30000, 'description' => 'Versi baru']);
});

it('deletes a transaction owned by the authenticated user', function (): void {
    $user = User::factory()->create();
    $transaction = Transaction::factory()->for($user)->create();
    $this->actingAs($user);

    Livewire::test(TransactionIndex::class)
        ->call('confirmDelete', $transaction->id)
        ->call('delete');

    $this->assertDatabaseMissing('transactions', ['id' => $transaction->id]);
});

it('does not show or allow editing another users transaction', function (): void {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $transaction = Transaction::factory()->for($owner)->create(['description' => 'Rahasia pemilik']);
    $this->actingAs($otherUser);

    Livewire::test(TransactionIndex::class)
        ->assertDontSee('Rahasia pemilik')
        ->call('edit', $transaction->id)
        ->assertNotFound();
});

it('does not allow deleting another users transaction', function (): void {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $transaction = Transaction::factory()->for($owner)->create();
    $this->actingAs($otherUser);

    Livewire::test(TransactionIndex::class)
        ->call('confirmDelete', $transaction->id)
        ->assertNotFound();

    $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'user_id' => $owner->id]);
});

it('calculates the balance from opening balance and owned transactions', function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $user->financialSetting()->update(['opening_balance' => 100000]);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 50000, 'transaction_date' => '2026-12-02']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 20000, 'transaction_date' => '2026-12-03']);
    Transaction::factory()->for($otherUser)->create(['type' => 'income', 'amount' => 900000, 'transaction_date' => '2026-12-04']);

    $summary = app(BalanceSummaryService::class)->summarize($user);

    expect($summary['balance'])->toBe(130000)
        ->and($summary['monthly_income'])->toBe(50000)
        ->and($summary['monthly_expense'])->toBe(20000);
    Carbon::setTestNow();
});

it('does not count transactions before the opening balance date twice', function (): void {
    $user = User::factory()->create();
    $user->financialSetting()->update(['opening_balance' => 200000, 'opening_balance_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 50000, 'transaction_date' => '2026-12-09']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 30000, 'transaction_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 10000, 'transaction_date' => '2026-12-11']);

    $summary = app(BalanceSummaryService::class)->summarize($user);

    expect($summary['balance'])->toBe(220000);
});

it('shows actual dashboard totals and the latest owned transactions', function (): void {
    $user = User::factory()->create();
    $user->financialSetting()->update(['opening_balance' => 80000]);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 40000, 'description' => 'Bayaran proyek', 'transaction_date' => now()->startOfMonth()->toDateString()]);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 12000, 'description' => 'Tagihan listrik', 'transaction_date' => now()->startOfMonth()->toDateString()]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Rp108.000')
        ->assertSee('Rp40.000')
        ->assertSee('Rp12.000')
        ->assertSee('Bayaran proyek')
        ->assertSee('Tagihan listrik');
});

it('paginates and filters transactions by search, type, and date range', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['type' => 'income', 'description' => 'Pemasukan khusus', 'transaction_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'description' => 'Pengeluaran khusus', 'transaction_date' => '2026-12-11']);
    Transaction::factory()->for($user)->count(10)->create(['type' => 'expense', 'description' => 'Transaksi tambahan', 'transaction_date' => '2026-12-12']);
    $this->actingAs($user);

    Livewire::test(TransactionIndex::class)
        ->assertSee('Transaksi tambahan')
        ->assertSeeHtml('aria-label="Pagination Navigation"')
        ->set('search', 'Pemasukan khusus')
        ->assertSee('Pemasukan khusus')
        ->assertDontSee('Pengeluaran khusus')
        ->set('search', '')
        ->set('filterType', 'income')
        ->assertSee('Pemasukan khusus')
        ->assertDontSee('Pengeluaran khusus')
        ->set('filterType', '')
        ->set('fromDate', '2026-12-11')
        ->set('toDate', '2026-12-11')
        ->assertSee('Pengeluaran khusus')
        ->assertDontSee('Pemasukan khusus');
});
