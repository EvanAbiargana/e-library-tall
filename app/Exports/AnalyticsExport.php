<?php

namespace App\Exports;

use App\Support\AnalyticsSections;
use App\Support\LoanAnalytics;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AnalyticsExport implements Export, WithMultipleSheets
{
    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(private array $report) {}

    /**
     * @return list<AnalyticsSheet>
     */
    public function sheets(): array
    {
        /** @var LoanAnalytics $analytics */
        $analytics = $this->report['analytics'];
        $periode = $analytics->from->format('d/m/Y').' – '.$analytics->to->format('d/m/Y');

        return array_map(
            fn (array $section) => new AnalyticsSheet($section['title'], $periode, $section['headings'], $section['rows']),
            AnalyticsSections::from($this->report),
        );
    }
}
