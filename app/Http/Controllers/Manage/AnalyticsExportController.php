<?php

namespace App\Http\Controllers\Manage;

use App\Exports\AnalyticsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Models\ActivityLog;
use App\Models\Loan;
use App\Support\AnalyticsReport;
use App\Support\AnalyticsSections;
use App\Support\LoanAnalytics;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AnalyticsExportController extends Controller
{
    public function excel(AnalyticsRequest $request): Response
    {
        $report = $this->report($request);
        $this->audit('export_analytics_excel', $report);

        return Excel::download(new AnalyticsExport($report), $this->filename('xlsx'));
    }

    public function pdf(AnalyticsRequest $request): Response
    {
        // Font bawaan dompdf tidak punya huruf Mandarin, jadi PDF memakai bahasa yang didukung.
        // Dilakukan sebelum data dibuat karena nama hari ikut bahasa yang aktif.
        if (! in_array(app()->getLocale(), ['id', 'en'], true)) {
            App::setLocale('en');
        }

        $report = $this->report($request);
        $this->audit('export_analytics_pdf', $report);

        try {
            return Pdf::loadView('manage.analytics.pdf', $report + [
                'sections' => AnalyticsSections::from($report),
                'printedBy' => $request->user()?->name,
                'printedAt' => now(),
            ])->setPaper('a4', 'portrait')->download($this->filename('pdf'));
        } catch (Throwable $e) {
            Log::error('analytics.pdf_failed', ['error' => $e->getMessage(), 'by' => auth()->id()]);

            return back()->with('error', __('Gagal membuat PDF. Coba lagi atau gunakan Excel.'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function report(AnalyticsRequest $request): array
    {
        Loan::expireOverdue();

        return AnalyticsReport::build($request->analytics(), (bool) $request->user()?->isAdmin());
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function audit(string $activity, array $report): void
    {
        /** @var LoanAnalytics $analytics */
        $analytics = $report['analytics'];
        $from = $analytics->from->toDateString();
        $to = $analytics->to->toDateString();

        ActivityLog::record($activity, "Analitik peminjaman (dari: {$from}, sampai: {$to})");
        Log::info('analytics.'.$activity, ['from' => $from, 'to' => $to, 'by' => auth()->id()]);
    }

    private function filename(string $extension): string
    {
        return 'analitik-peminjaman-'.now()->format('Ymd-His').'.'.$extension;
    }
}
