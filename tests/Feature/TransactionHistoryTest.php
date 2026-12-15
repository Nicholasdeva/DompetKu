<?php

use App\Livewire\History\TransactionHistory;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BalanceSummaryService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-15 12:00:00'));
});

afterEach(function (): void {
    $this->travelBack();
});

it('shows only the authenticated users transactions and summarizes that users results', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Transaksi milik saya', 'type' => 'income', 'amount' => 120000, 'transaction_date' => '2026-12-14']);
    Transaction::factory()->for($otherUser)->create(['description' => 'Data rahasia pengguna lain', 'type' => 'income', 'amount' => 990000, 'transaction_date' => '2026-12-14']);

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->assertSee('Transaksi milik saya')
        ->assertDontSee('Data rahasia pengguna lain')
        ->assertSee('Rp120.000')
        ->assertDontSee('Rp990.000');

    $this->actingAs($user)->get(route('history'))->assertOk()->assertSee('Riwayat transaksi');
});

it('shows transaction details for its owner and returns not found for another users transaction', function (): void {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $transaction = Transaction::factory()->for($owner)->create(['description' => 'Rincian privat', 'amount' => 76500]);

    $this->get(route('history.show', $transaction))->assertRedirect(route('login'));
    $this->actingAs($owner)->get(route('history.show', $transaction))
        ->assertOk()
        ->assertSee('Rincian privat')
        ->assertSee('Rp76.500')
        ->assertSee('Waktu pencatatan')
        ->assertSee(route('transactions', ['edit' => $transaction->id]));

    $this->actingAs($otherUser)->get(route('history.show', $transaction))->assertNotFound();
});

it('filters by transaction type and by an owned category of the matching type', function (): void {
    $user = User::factory()->create();
    $incomeCategory = $user->categories()->where('type', 'income')->firstOrFail();
    $expenseCategory = $user->categories()->where('type', 'expense')->firstOrFail();
    Transaction::factory()->for($user)->create(['category_id' => $incomeCategory->id, 'description' => 'Gaji terfilter', 'type' => 'income', 'amount' => 100000, 'transaction_date' => '2026-12-12']);
    Transaction::factory()->for($user)->create(['category_id' => $expenseCategory->id, 'description' => 'Makan terfilter', 'type' => 'expense', 'amount' => 25000, 'transaction_date' => '2026-12-13']);

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->set('type', 'income')
        ->call('applyFilters')
        ->assertSee('Gaji terfilter')
        ->assertDontSee('Makan terfilter')
        ->assertSee('Rp100.000')
        ->assertSee('Rp0')
        ->set('categoryId', (string) $incomeCategory->id)
        ->call('applyFilters')
        ->assertSee('Gaji terfilter')
        ->assertDontSee('Makan terfilter');
});

it('combines date, type, category, and search filters in the same result summary', function (): void {
    $user = User::factory()->create();
    $incomeCategory = $user->categories()->where('type', 'income')->firstOrFail();
    Transaction::factory()->for($user)->create(['category_id' => $incomeCategory->id, 'description' => 'Bonus proyek khusus', 'type' => 'income', 'amount' => 45000, 'transaction_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['category_id' => $incomeCategory->id, 'description' => 'Gaji bulanan', 'type' => 'income', 'amount' => 100000, 'transaction_date' => '2026-12-11']);
    Transaction::factory()->for($user)->create(['description' => 'Belanja kebutuhan', 'type' => 'expense', 'amount' => 12000, 'transaction_date' => '2026-12-12']);

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->set('dateRange', 'custom')
        ->set('startDate', '2026-12-10')
        ->set('endDate', '2026-12-12')
        ->set('type', 'income')
        ->set('categoryId', (string) $incomeCategory->id)
        ->set('search', 'khusus')
        ->call('applyFilters')
        ->assertSee('Bonus proyek khusus')
        ->assertDontSee('Gaji bulanan')
        ->assertDontSee('Belanja kebutuhan')
        ->assertSee('Rp45.000')
        ->assertSee('Rp0')
        ->assertSee('1 catatan');
});

it('applies preset and inclusive custom date ranges', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Awal custom', 'type' => 'income', 'amount' => 10000, 'transaction_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['description' => 'Akhir custom', 'type' => 'expense', 'amount' => 3000, 'transaction_date' => '2026-12-12']);
    Transaction::factory()->for($user)->create(['description' => 'Di luar rentang', 'type' => 'income', 'amount' => 90000, 'transaction_date' => '2026-12-13']);
    $component = Livewire::actingAs($user)->test(TransactionHistory::class);

    $component->set('dateRange', 'custom')
        ->set('startDate', '2026-12-10')
        ->set('endDate', '2026-12-12')
        ->call('applyFilters')
        ->assertSee('Awal custom')
        ->assertSee('Akhir custom')
        ->assertDontSee('Di luar rentang')
        ->assertSee('Rp7.000')
        ->set('dateRange', 'last_7_days')
        ->call('applyFilters')
        ->assertSee('Awal custom');
});

it('uses the expected calendar boundaries for all date presets', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Transaksi tepat hari ini', 'transaction_date' => '2026-12-15']);
    Transaction::factory()->for($user)->create(['description' => 'Transaksi batas tujuh hari', 'transaction_date' => '2026-12-09']);
    Transaction::factory()->for($user)->create(['description' => 'Transaksi bulan berjalan', 'transaction_date' => '2026-12-01']);
    Transaction::factory()->for($user)->create(['description' => 'Transaksi bulan sebelumnya', 'transaction_date' => '2026-11-30']);
    Transaction::factory()->for($user)->create(['description' => 'Transaksi di luar rentang', 'transaction_date' => '2026-10-31']);
    $component = Livewire::actingAs($user)->test(TransactionHistory::class);

    $component->set('dateRange', 'today')->call('applyFilters')
        ->assertSee('Transaksi tepat hari ini')->assertDontSee('Transaksi batas tujuh hari');
    $component->set('dateRange', 'last_7_days')->call('applyFilters')
        ->assertSee('Transaksi batas tujuh hari')->assertDontSee('Transaksi bulan sebelumnya');
    $component->set('dateRange', 'last_30_days')->call('applyFilters')
        ->assertSee('Transaksi bulan berjalan')->assertSee('Transaksi bulan sebelumnya');
    $component->set('dateRange', 'this_month')->call('applyFilters')
        ->assertSee('Transaksi bulan berjalan')->assertDontSee('Transaksi bulan sebelumnya');
    $component->set('dateRange', 'last_month')->call('applyFilters')
        ->assertSee('Transaksi bulan sebelumnya')->assertDontSee('Transaksi bulan berjalan')->assertDontSee('Transaksi di luar rentang');
});

it('rejects invalid custom ranges, foreign categories, and unapproved sorting values', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $foreignCategory = $otherUser->categories()->where('type', 'expense')->firstOrFail();

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->set('dateRange', 'custom')
        ->set('startDate', '2026-12-16')
        ->set('endDate', '2026-12-10')
        ->call('applyFilters')
        ->assertHasErrors('endDate')
        ->set('dateRange', 'last_30_days')
        ->set('type', 'expense')
        ->set('categoryId', (string) $foreignCategory->id)
        ->call('applyFilters')
        ->assertHasErrors('categoryId')
        ->set('categoryId', '')
        ->set('categoryId', (string) $user->categories()->where('type', 'income')->value('id'))
        ->call('applyFilters')
        ->assertHasErrors('categoryId')
        ->set('categoryId', '')
        ->set('sort', 'amount desc; drop table transactions')
        ->call('applyFilters')
        ->assertHasErrors('sort');

    $this->assertDatabaseCount('transactions', 0);
});

it('searches transaction descriptions safely and reports the filtered totals', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Kopi pagi', 'type' => 'income', 'amount' => 50000, 'transaction_date' => '2026-12-12']);
    Transaction::factory()->for($user)->create(['description' => 'Kopi sore', 'type' => 'expense', 'amount' => 12000, 'transaction_date' => '2026-12-13']);
    Transaction::factory()->for($user)->create(['description' => 'Belanja rumah', 'type' => 'expense', 'amount' => 90000, 'transaction_date' => '2026-12-14']);

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->set('search', 'Kopi')
        ->call('applyFilters')
        ->assertSee('Kopi pagi')
        ->assertSee('Kopi sore')
        ->assertDontSee('Belanja rumah')
        ->assertSee('Rp50.000')
        ->assertSee('Rp12.000')
        ->assertSee('2')
        ->set('search', "' OR 1=1 --")
        ->call('applyFilters')
        ->assertDontSee('Kopi pagi')
        ->assertDontSee('Belanja rumah');
});

it('sorts the filtered transactions by date and amount using allowed sort options', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Jumlah kecil', 'amount' => 5000, 'transaction_date' => '2026-12-14']);
    Transaction::factory()->for($user)->create(['description' => 'Jumlah besar tanggal lama', 'amount' => 90000, 'transaction_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['description' => 'Tanggal baru', 'amount' => 12000, 'transaction_date' => '2026-12-15']);
    $component = Livewire::actingAs($user)->test(TransactionHistory::class);

    $component->assertSeeInOrder(['Tanggal baru', 'Jumlah kecil', 'Jumlah besar tanggal lama'])
        ->set('sort', 'date_asc')
        ->call('applyFilters')
        ->assertSeeInOrder(['Jumlah besar tanggal lama', 'Jumlah kecil', 'Tanggal baru'])
        ->set('sort', 'amount_desc')
        ->call('applyFilters')
        ->assertSeeInOrder(['Jumlah besar tanggal lama', 'Tanggal baru', 'Jumlah kecil'])
        ->set('sort', 'amount_asc')
        ->call('applyFilters')
        ->assertSeeInOrder(['Jumlah kecil', 'Tanggal baru', 'Jumlah besar tanggal lama']);
});

it('paginates results using the selected page size and resets to the first page after filtering', function (): void {
    $user = User::factory()->create();
    foreach (range(1, 27) as $number) {
        Transaction::factory()->for($user)->create([
            'description' => sprintf('Riwayat %02d', $number),
            'transaction_date' => '2026-12-15',
        ]);
    }

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->assertSee('Riwayat 27')
        ->assertDontSee('Riwayat 17')
        ->call('setPage', 2)
        ->assertSee('Riwayat 17')
        ->set('perPage', '25')
        ->call('applyFilters')
        ->assertSee('Riwayat 27')
        ->assertSee('Riwayat 03')
        ->assertDontSee('Riwayat 02')
        ->call('setPage', 2)
        ->assertSee('Riwayat 02')
        ->set('perPage', '50')
        ->call('applyFilters')
        ->assertSee('Riwayat 01')
        ->assertSee('50');
});

it('keeps filtered summaries separate from balance calculations', function (): void {
    $user = User::factory()->create();
    $user->financialSetting()->update(['opening_balance' => 300000, 'opening_balance_date' => '2026-12-01']);
    Transaction::factory()->for($user)->create(['description' => 'Gaji', 'type' => 'income', 'amount' => 200000, 'transaction_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['description' => 'Belanja', 'type' => 'expense', 'amount' => 50000, 'transaction_date' => '2026-12-11']);
    $balanceBefore = app(BalanceSummaryService::class)->summarize($user)['balance'];

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->set('type', 'expense')
        ->call('applyFilters')
        ->assertSee('Rp0')
        ->assertSee('Rp50.000');

    expect(app(BalanceSummaryService::class)->summarize($user)['balance'])->toBe($balanceBefore);
});

it('shows uncategorized and inactive-category transactions in the history and detail page', function (): void {
    $user = User::factory()->create();
    $inactiveCategory = $user->categories()->where('type', 'expense')->firstOrFail();
    $inactiveCategory->update(['is_active' => false]);
    $uncategorized = Transaction::factory()->for($user)->create(['description' => 'Transaksi tanpa kategori', 'category_id' => null, 'transaction_date' => '2026-12-14']);
    Transaction::factory()->for($user)->create(['description' => 'Kategori lama nonaktif', 'category_id' => $inactiveCategory->id, 'type' => 'expense', 'transaction_date' => '2026-12-13']);

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->assertSee('Transaksi tanpa kategori')
        ->assertSee('Tanpa kategori')
        ->assertSee('Kategori lama nonaktif')
        ->assertSee($inactiveCategory->name);
    $this->actingAs($user)->get(route('history.show', $uncategorized))->assertOk()->assertSee('Tanpa kategori');
});

it('shows separate empty states for a new account and filters with no matches', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->assertSee('Belum ada transaksi')
        ->set('search', 'tidak ditemukan')
        ->call('applyFilters')
        ->assertSee('Pencarian tidak menemukan hasil')
        ->assertSee('Reset filter');
});

it('shows a filter empty state when existing transactions fall outside the selected period', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Transaksi tahun lalu', 'transaction_date' => '2025-12-15']);

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->assertSee('Tidak ada transaksi yang cocok')
        ->set('dateRange', 'custom')
        ->set('startDate', '2026-12-01')
        ->set('endDate', '2026-12-15')
        ->call('applyFilters')
        ->assertDontSee('Transaksi tahun lalu')
        ->assertSee('Tidak ada transaksi yang cocok');
});

it('deletes an owned transaction only after confirmation and rejects foreign transaction IDs', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $owned = Transaction::factory()->for($user)->create(['description' => 'Akan dihapus']);
    $foreign = Transaction::factory()->for($otherUser)->create(['description' => 'Tidak boleh dihapus']);

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->call('confirmDelete', $foreign->id)
        ->assertNotFound();

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->call('confirmDelete', $owned->id)
        ->assertSet('deletingId', $owned->id)
        ->call('delete')
        ->assertSet('deletingId', null)
        ->assertSee('Transaksi berhasil dihapus.');

    $this->assertDatabaseMissing('transactions', ['id' => $owned->id]);
    $this->assertDatabaseHas('transactions', ['id' => $foreign->id, 'user_id' => $otherUser->id]);
});

it('opens the existing transaction editor from the history detail page', function (): void {
    $user = User::factory()->create();
    $transaction = Transaction::factory()->for($user)->create(['description' => 'Siap diedit']);

    $this->actingAs($user)->get(route('transactions', ['edit' => $transaction->id]))
        ->assertOk()
        ->assertSee('Edit transaksi');
    $this->get(route('transactions', ['edit' => 999999]))->assertNotFound();

    $otherUser = User::factory()->create();
    $foreignTransaction = Transaction::factory()->for($otherUser)->create();
    $this->get(route('transactions', ['edit' => $foreignTransaction->id]))->assertNotFound();
});
