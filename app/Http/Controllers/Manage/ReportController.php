<?php

namespace App\Http\Controllers\Manage;

use App\DataTables\LoanReportDataTable;
use App\Exports\LoansExport;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Loan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class ReportController extends Controller
{
    private const PDF_MAX_ROWS = 1000;

    public function index(LoanReportDataTable $dataTable)
    {
        Loan::expireOverdue();

        return $dataTable->render('manage.reports.index');
    }

    public function print(Request $request)
    {
        $data = $this->reportData($request);
        $this->audit('print_report', $data['status'], $data['from'], $data['to'], $data['loans']->count());

        return view('manage.reports.print', $data);
    }

    public function pdf(Request $request)
    {
        // Font bawaan dompdf (DejaVu Sans) tidak punya huruf Mandarin/Arab, jadi PDF memakai bahasa yang didukung
        if (! in_array(app()->getLocale(), ['id', 'en'], true)) {
            App::setLocale('en');
        }

        $data = $this->reportData($request);

        if ($data['loans']->count() > self::PDF_MAX_ROWS) {
            return back()->with('error', __('Data terlalu banyak untuk PDF (maks 1000 baris). Persempit filter atau gunakan Excel.'));
        }

        $this->audit('export_pdf', $data['status'], $data['from'], $data['to'], $data['loans']->count());

        try {
            return Pdf::loadView('manage.reports.pdf', $data)
                ->setPaper('a4', 'landscape')
                ->download($this->filename('pdf'));
        } catch (Throwable $e) {
            Log::error('report.pdf_failed', ['error' => $e->getMessage(), 'by' => auth()->id()]);

            return back()->with('error', __('Gagal membuat PDF. Coba lagi atau gunakan Excel.'));
        }
    }

    public function excel(Request $request)
    {
        [$status, $from, $to] = $this->filters($request);

        Loan::expireOverdue();

        $rows = Loan::filterReport($status, $from, $to)->count();
        $this->audit('export_excel', $status, $from, $to, $rows);

        return Excel::download(new LoansExport($status, $from, $to), $this->filename('xlsx'));
    }

    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(Loan::STATUSES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return [$filters['status'] ?? null, $filters['from'] ?? null, $filters['to'] ?? null];
    }

    private function reportData(Request $request): array
    {
        [$status, $from, $to] = $this->filters($request);

        Loan::expireOverdue();

        $loans = Loan::with(['user:id,name,email', 'book:id,title,author', 'bookItem:id,code', 'approver:id,name'])
            ->filterReport($status, $from, $to)
            ->orderBy('requested_at')
            ->get();

        $periode = match (true) {
            $from && $to => Carbon::parse($from)->format('d/m/Y').' '.__('s/d').' '.Carbon::parse($to)->format('d/m/Y'),
            (bool) $from => __('Sejak').' '.Carbon::parse($from)->format('d/m/Y'),
            (bool) $to => __('Sampai').' '.Carbon::parse($to)->format('d/m/Y'),
            default => __('Semua periode'),
        };

        return [
            'loans' => $loans,
            'periode' => $periode,
            'statusLabel' => $status ? __(ucfirst($status)) : __('Semua'),
            'summary' => $loans->countBy('status'),
            'printedBy' => auth()->user()->name,
            'printedAt' => now(),
            'status' => $status,
            'from' => $from,
            'to' => $to,
        ];
    }

    private function audit(string $activity, ?string $status, ?string $from, ?string $to, int $rows): void
    {
        $detail = sprintf(
            'Laporan peminjaman (dari: %s, sampai: %s, status: %s, %d data)',
            $from ?? '-', $to ?? '-', $status ?? 'semua', $rows
        );

        ActivityLog::record($activity, $detail);
        Log::info('report.'.$activity, ['status' => $status, 'from' => $from, 'to' => $to, 'rows' => $rows, 'by' => auth()->id()]);
    }

    private function filename(string $extension): string
    {
        return 'laporan-peminjaman-'.now()->format('Ymd-His').'.'.$extension;
    }
}
