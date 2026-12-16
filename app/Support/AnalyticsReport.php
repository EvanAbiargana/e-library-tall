<?php

namespace App\Support;

final class AnalyticsReport
{
    /**
     * Semua data halaman analitik. Dipakai halaman, Excel, dan PDF.
     * Data login dan membaca hanya diisi untuk admin.
     *
     * @return array<string, mixed>
     */
    public static function build(LoanAnalytics $analytics, bool $isAdmin): array
    {
        $summary = $analytics->summary();
        $previous = $analytics->previousTotal();
        $trend = $analytics->dailyTrend();
        $members = MemberActivity::forPeriod($analytics);
        $history = $members->memberHistory();

        return [
            'analytics' => $analytics,
            'summary' => $summary,
            'previous' => $previous,
            // Perubahan jumlah pengajuan dibanding rentang sebelumnya (null bila sebelumnya 0)
            'change' => $previous > 0 ? round(($summary['total'] - $previous) / $previous * 100, 1) : null,
            'trend' => $trend,
            'trendMax' => max(1, (int) $trend->max('total')),
            'popularBooks' => $analytics->popularBooks(10),
            'categories' => $analytics->byCategory(),
            'patterns' => $analytics->timePatterns(),
            'weekdayNames' => collect(range(1, 7))->mapWithKeys(
                fn (int $day) => [$day => now()->startOfWeek()->addDays($day - 1)->translatedFormat('l')]
            ),
            'service' => $analytics->service(),
            'stock' => $analytics->stock(),
            'itemConditions' => $analytics->itemConditions(),
            'waiting' => $analytics->waitingForStock(),
            'isAdmin' => $isAdmin,
            'membership' => $members->membership(),
            'topBorrowers' => $members->topBorrowers(),
            'neverBorrowed' => $members->neverBorrowed(),
            'memberHistory' => $history,
            'frequency' => $members->frequencyCounts($history),
            // Login dan kebiasaan membaca hanya untuk admin
            'logins' => $isAdmin ? $members->logins() : null,
            'reading' => $isAdmin ? $members->reading() : null,
            'topBooksRead' => $isAdmin ? $members->topBooksRead() : collect(),
            'topReaders' => $isAdmin ? $members->topReaders() : collect(),
        ];
    }
}
