<?php

namespace App\Http\Controllers;

use App\Services\FinancialReportService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function pdf(Request $request, FinancialReportService $reports): StreamedResponse
    {
        $user = $request->user();
        $export = $reports->exportSummary($user, $request->query());
        $transactions = $reports->exportQuery($user, $export['filters'])->cursor();
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('reports.pdf', ['user' => $user, 'export' => $export, 'transactions' => $transactions])->render(), 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();
        $content = $pdf->output();

        return response()->streamDownload(
            static function () use ($content): void {
                echo $content;
            },
            $export['filename'].'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function excel(Request $request, FinancialReportService $reports): StreamedResponse
    {
        $user = $request->user();
        $export = $reports->exportSummary($user, $request->query());
        $spreadsheet = new Spreadsheet;
        $summarySheet = $spreadsheet->getActiveSheet();
        $summarySheet->setTitle('Ringkasan');
        $summarySheet->setCellValue('A1', 'DOMPETKU · LAPORAN KEUANGAN');
        $summarySheet->setCellValue('A3', 'Nama pengguna');
        $summarySheet->setCellValueExplicit('B3', (string) $user->name, DataType::TYPE_STRING);
        $summarySheet->setCellValue('A4', 'Periode');
        $summarySheet->setCellValue('B4', $export['period_label']);
        $summarySheet->setCellValue('A5', 'Rentang tanggal');
        $summarySheet->setCellValue('B5', $export['start']->format('d/m/Y').' – '.$export['end']->format('d/m/Y'));
        $summarySheet->setCellValue('A7', 'Ringkasan');
        $summarySheet->fromArray([
            ['Total pemasukan', $export['summary']['income']],
            ['Total pengeluaran', $export['summary']['expense']],
            ['Arus kas bersih', $export['summary']['cash_flow']],
            ['Jumlah transaksi pemasukan', $export['summary']['income_count']],
            ['Jumlah transaksi pengeluaran', $export['summary']['expense_count']],
            ['Jumlah seluruh transaksi', $export['summary']['transaction_count']],
            ['Rata-rata nilai transaksi', $export['summary']['average_transaction']],
        ], null, 'A8');
        $summarySheet->getStyle('A1')->getFont()->setBold(true)->setSize(15);
        $summarySheet->getStyle('A7:B7')->getFont()->setBold(true);
        $summarySheet->getStyle('B8:B10')->getNumberFormat()->setFormatCode('"Rp" #,##0;[Red]-"Rp" #,##0');
        $summarySheet->getStyle('B14')->getNumberFormat()->setFormatCode('"Rp" #,##0;[Red]-"Rp" #,##0');
        $summarySheet->getColumnDimension('A')->setWidth(34);
        $summarySheet->getColumnDimension('B')->setWidth(30);

        $detailSheet = new Worksheet($spreadsheet, 'Detail Transaksi');
        $spreadsheet->addSheet($detailSheet);
        $detailSheet->fromArray(['Tanggal', 'Deskripsi', 'Kategori', 'Jenis', 'Nominal'], null, 'A1');
        $detailSheet->getStyle('A1:E1')->getFont()->setBold(true);
        $detailSheet->freezePane('A2');
        $detailSheet->setAutoFilter('A1:E1');
        $rowNumber = 2;

        foreach ($reports->exportQuery($user, $export['filters'])->cursor() as $transaction) {
            $detailSheet->setCellValue('A'.$rowNumber, ExcelDate::PHPToExcel($transaction->transaction_date));
            $detailSheet->getStyle('A'.$rowNumber)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $detailSheet->setCellValueExplicit('B'.$rowNumber, (string) ($transaction->description ?? ''), DataType::TYPE_STRING);
            $detailSheet->setCellValueExplicit('C'.$rowNumber, (string) ($transaction->category_name ?? 'Tanpa kategori'), DataType::TYPE_STRING);
            $detailSheet->setCellValueExplicit('D'.$rowNumber, $transaction->type === 'income' ? 'Pemasukan' : 'Pengeluaran', DataType::TYPE_STRING);
            $detailSheet->setCellValue('E'.$rowNumber, (int) $transaction->amount);
            $detailSheet->getStyle('E'.$rowNumber)->getNumberFormat()->setFormatCode('"Rp" #,##0');
            $rowNumber++;
        }

        foreach (['A' => 15, 'B' => 42, 'C' => 24, 'D' => 20, 'E' => 22] as $column => $width) {
            $detailSheet->getColumnDimension($column)->setWidth($width);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(
            static function () use ($writer, $spreadsheet): void {
                $writer->save('php://output');
                $spreadsheet->disconnectWorksheets();
            },
            $export['filename'].'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }
}
