<?php

use App\Livewire\Reports\FinancialReport;
use App\Models\Transaction;
use App\Models\User;
use App\Services\FinancialReportService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function reportFilters(array $overrides = []): array
{
    return array_merge([
        'period' => 'this_month',
        'startDate' => null,
        'endDate' => null,
        'search' => '',
        'type' => 'all',
        'categoryId' => null,
        'sort' => 'desc',
    ], $overrides);
}

it('calculates period totals, counts, average, and cash flow without opening balance', function (): void {
    $user = User::factory()->create();
    $user->financialSetting()->update(['opening_balance' => 700000, 'opening_balance_date' => '2026-12-01']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 120000, 'transaction_date' => '2026-12-05']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 80000, 'transaction_date' => '2026-12-14']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 50000, 'transaction_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 30000, 'transaction_date' => '2026-12-15']);

    $summary = app(FinancialReportService::class)->build($user, reportFilters())['summary'];

    expect($summary)->toBe([
        'income' => 200000,
        'expense' => 80000,
        'cash_flow' => 120000,
        'income_count' => 2,
        'expense_count' => 2,
        'transaction_count' => 4,
        'average_transaction' => 70000,
    ]);
});

it('builds daily and monthly trends from aggregated transactions', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 90000, 'transaction_date' => '2026-12-15']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 20000, 'transaction_date' => '2026-12-14']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 40000, 'transaction_date' => '2026-11-20']);

    $service = app(FinancialReportService::class);
    $daily = $service->build($user, reportFilters())['trend'];
    $monthly = $service->build($user, reportFilters(['period' => '3_months']))['trend'];

    expect($daily['grouped_by'])->toBe('day')
        ->and($daily['income'][14])->toBe(90000)
        ->and($daily['expense'][13])->toBe(20000)
        ->and($monthly['grouped_by'])->toBe('month')
        ->and($monthly['income'])->toBe([0, 40000, 90000]);
});

it('shows expense distribution including inactive categories and uncategorized transactions', function (): void {
    $user = User::factory()->create();
    $active = $user->categories()->where('type', 'expense')->where('name', 'Makanan')->firstOrFail();
    $inactive = $user->categories()->where('type', 'expense')->where('name', 'Tagihan')->firstOrFail();
    $inactive->update(['is_active' => false]);
    Transaction::factory()->for($user)->create(['category_id' => $active->id, 'type' => 'expense', 'amount' => 30000, 'transaction_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['category_id' => $inactive->id, 'type' => 'expense', 'amount' => 60000, 'transaction_date' => '2026-12-11']);
    Transaction::factory()->for($user)->create(['category_id' => null, 'type' => 'expense', 'amount' => 10000, 'transaction_date' => '2026-12-12']);

    $report = app(FinancialReportService::class)->build($user, reportFilters());

    expect($report['categories'])->toHaveCount(3)
        ->and($report['categories'][0]['name'])->toBe('Tagihan')
        ->and($report['categories'][0]['percentage'])->toBe(60.0)
        ->and(collect($report['categories'])->firstWhere('name', 'Tanpa kategori')['amount'])->toBe(10000)
        ->and($report['transactions']->getCollection()->contains(fn (Transaction $transaction): bool => $transaction->category === null))->toBeTrue();
});

it('validates period and custom date filters and applies custom boundaries', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['amount' => 5000, 'type' => 'income', 'transaction_date' => '2026-12-01']);
    Transaction::factory()->for($user)->create(['amount' => 9000, 'type' => 'expense', 'transaction_date' => '2026-12-05']);
    Transaction::factory()->for($user)->create(['amount' => 8000, 'type' => 'income', 'transaction_date' => '2026-12-06']);
    $service = app(FinancialReportService::class);

    expect($service->build($user, reportFilters(['period' => 'previous_month']))['summary']['income'])->toBe(0)
        ->and($service->build($user, reportFilters(['period' => 'custom', 'startDate' => '2026-12-01', 'endDate' => '2026-12-05']))['summary']['cash_flow'])->toBe(-4000);

    expect(fn () => $service->build($user, reportFilters(['period' => 'invalid'])))->toThrow(ValidationException::class)
        ->and(fn () => $service->build($user, reportFilters(['period' => 'custom', 'startDate' => '2026-12-07', 'endDate' => '2026-12-05'])))->toThrow(ValidationException::class)
        ->and(fn () => $service->build($user, reportFilters(['period' => 'custom', 'startDate' => 'not-a-date', 'endDate' => '2026-12-10'])))->toThrow(ValidationException::class);
});

it('compares the selected period to the immediately preceding equal-length period', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 100000, 'transaction_date' => '2026-11-16']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 40000, 'transaction_date' => '2026-11-20']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 150000, 'transaction_date' => '2026-12-01']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 50000, 'transaction_date' => '2026-12-10']);

    $comparison = app(FinancialReportService::class)->build($user, reportFilters())['comparison'];

    expect($comparison['income'])->toBe(['current' => 150000, 'previous' => 100000, 'difference' => 50000, 'percentage' => 50.0])
        ->and($comparison['expense'])->toBe(['current' => 50000, 'previous' => 40000, 'difference' => 10000, 'percentage' => 25.0])
        ->and($comparison['cash_flow']['current'])->toBe(100000);
});

it('keeps report queries scoped to the authenticated user and shows uncategorized rows', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Data saya', 'amount' => 12000, 'category_id' => null, 'transaction_date' => '2026-12-14']);
    Transaction::factory()->for($other)->create(['description' => 'Data rahasia', 'amount' => 990000, 'transaction_date' => '2026-12-14']);

    $this->actingAs($user)->get(route('reports'))
        ->assertOk()
        ->assertSee('Data saya')
        ->assertSee('Tanpa kategori')
        ->assertDontSee('Data rahasia')
        ->assertDontSee('Rp990.000');
    $this->get(route('reports.export.pdf', reportFilters()))->assertOk()->assertDontSee('Data rahasia');
    $this->get(route('reports.export.excel', reportFilters()))->assertOk()->assertDontSee('Data rahasia');
});

it('requires authentication for both report exports', function (): void {
    $this->get(route('reports.export.pdf', reportFilters()))->assertRedirect(route('login'));
    $this->get(route('reports.export.excel', reportFilters()))->assertRedirect(route('login'));
});

it('rejects a category filter owned by another user', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $foreignCategory = $other->categories()->where('type', 'expense')->firstOrFail();

    expect(fn () => app(FinancialReportService::class)->build($user, reportFilters(['categoryId' => $foreignCategory->id])))
        ->toThrow(ValidationException::class);
});

it('exports a valid PDF and XLSX workbook with summary and transaction sheets', function (): void {
    $user = User::factory()->create(['name' => '=HYPERLINK("https://example.invalid","nama")']);
    Transaction::factory()->for($user)->create(['description' => 'Ekspor pemasukan', 'type' => 'income', 'amount' => 250000, 'transaction_date' => '2026-12-12']);
    Transaction::factory()->for($user)->create(['description' => 'Ekspor pengeluaran', 'type' => 'expense', 'amount' => 50000, 'transaction_date' => '2026-12-13']);
    $this->actingAs($user);

    $pdf = $this->get(route('reports.export.pdf', reportFilters()))->assertOk()->assertDownload('dompetku-laporan-20261201-20261215.pdf');
    expect($pdf->streamedContent())->toStartWith('%PDF-');

    $excel = $this->get(route('reports.export.excel', reportFilters()))->assertOk()->assertDownload('dompetku-laporan-20261201-20261215.xlsx');
    $content = $excel->streamedContent();
    expect(substr($content, 0, 2))->toBe('PK');

    $path = tempnam(sys_get_temp_dir(), 'dompetku-report-');
    file_put_contents($path, $content);
    $archive = new ZipArchive;
    expect($archive->open($path))->toBeTrue();
    $workbook = $archive->getFromName('xl/workbook.xml');
    $summarySheet = $archive->getFromName('xl/worksheets/sheet1.xml');
    $archive->close();
    unlink($path);

    expect($workbook)->toContain('Ringkasan')->toContain('Detail Transaksi')
        ->and($summarySheet)->not->toContain('<f>');
});

it('renders report filters through the Livewire page', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Baris laporan', 'type' => 'income', 'amount' => 72000, 'transaction_date' => '2026-12-15']);

    Livewire::actingAs($user)->test(FinancialReport::class)
        ->assertSee('Ringkasan')
        ->assertSee('Rp72.000')
        ->set('period', 'custom')
        ->set('startDate', '2026-12-15')
        ->set('endDate', '2026-12-15')
        ->call('applyFilters')
        ->assertSee('Baris laporan');
});
