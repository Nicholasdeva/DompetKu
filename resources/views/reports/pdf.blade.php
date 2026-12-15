<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Keuangan DompetKu</title>
    <style>
        @page { margin: 28px 32px; }
        body { color: #172b3e; font-family: DejaVu Sans, sans-serif; font-size: 10px; }
        h1 { color: #0b1f33; font-size: 20px; margin: 0; }
        h2 { color: #0b1f33; font-size: 13px; margin: 22px 0 8px; }
        p { margin: 5px 0; }
        .muted { color: #64748b; }
        .summary { border-collapse: collapse; margin-top: 14px; width: 100%; }
        .summary td { background: #f1f5f9; border: 1px solid #e2e8f0; padding: 9px; width: 25%; }
        .summary strong { color: #0b1f33; display: block; font-size: 12px; margin-top: 5px; }
        table.details { border-collapse: collapse; margin-top: 8px; width: 100%; }
        .details th { background: #0b1f33; color: #fff; text-align: left; }
        .details th, .details td { border: 1px solid #dbe3eb; padding: 6px; }
        .amount { text-align: right; white-space: nowrap; }
        .total { font-weight: bold; }
    </style>
</head>
<body>
    <h1>DompetKu · Laporan Keuangan</h1>
    <p class="muted">Nama pengguna: {{ $user->name }}</p>
    <p class="muted">Periode: {{ $export['period_label'] }} ({{ $export['start']->format('d/m/Y') }} – {{ $export['end']->format('d/m/Y') }})</p>

    <h2>Ringkasan periode</h2>
    <table class="summary"><tbody><tr>
        <td>Total pemasukan<strong>Rp{{ number_format($export['summary']['income'], 0, ',', '.') }}</strong></td>
        <td>Total pengeluaran<strong>Rp{{ number_format($export['summary']['expense'], 0, ',', '.') }}</strong></td>
        <td>Arus kas bersih<strong>{{ $export['summary']['cash_flow'] < 0 ? '−' : '' }}Rp{{ number_format(abs($export['summary']['cash_flow']), 0, ',', '.') }}</strong></td>
        <td>Jumlah transaksi<strong>{{ number_format($export['summary']['transaction_count'], 0, ',', '.') }}</strong></td>
    </tr></tbody></table>
    <p class="muted">Arus kas bersih adalah selisih pemasukan dan pengeluaran selama periode laporan. Saldo awal tidak termasuk pemasukan periode.</p>

    <h2>Rincian transaksi</h2>
    <table class="details"><thead><tr><th>Tanggal</th><th>Deskripsi</th><th>Kategori</th><th>Jenis</th><th class="amount">Nominal</th></tr></thead><tbody>
    @php($totalDetails = 0)
    @foreach ($transactions as $transaction)
        @php($totalDetails++)
        <tr><td>{{ $transaction->transaction_date->format('d/m/Y') }}</td><td>{{ $transaction->description ?: '—' }}</td><td>{{ $transaction->category_name ?? 'Tanpa kategori' }}</td><td>{{ $transaction->type === 'income' ? 'Pemasukan' : 'Pengeluaran' }}</td><td class="amount">{{ $transaction->type === 'expense' ? '−' : '+' }}Rp{{ number_format($transaction->amount, 0, ',', '.') }}</td></tr>
    @endforeach
    @if ($totalDetails === 0)<tr><td colspan="5" class="muted">Tidak ada transaksi pada filter rincian ini.</td></tr>@endif
    </tbody></table>
    <p class="total">Jumlah transaksi pada rincian: {{ number_format($totalDetails, 0, ',', '.') }}</p>
</body>
</html>
