<?php

namespace App\Support;

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\Loan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Statistik peminjaman untuk satu rentang tanggal (berdasarkan tanggal pengajuan).
 */
class LoanAnalytics
{
    /** Status yang berarti pengajuan akhirnya disetujui. */
    public const APPROVED_STATUSES = ['aktif', 'kadaluarsa'];

    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    /**
     * Rentang N hari terakhir, termasuk hari ini.
     */
    public static function lastDays(int $days): self
    {
        $to = CarbonImmutable::now()->endOfDay();

        return new self($to->subDays($days - 1)->startOfDay(), $to);
    }

    public function days(): int
    {
        return (int) $this->from->startOfDay()->diffInDays($this->to->startOfDay()) + 1;
    }

    /**
     * @return array{total: int, pending: int, approved: int, rejected: int, cancelled: int, approval_rate: float|null, borrowers: int, borrowed: int, by_status: array<string, int>}
     */
    public function summary(): array
    {
        $counts = $this->loans()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $byStatus = collect(Loan::STATUSES)
            ->mapWithKeys(fn (string $status) => [$status => (int) ($counts[$status] ?? 0)])
            ->all();

        $approved = $byStatus['aktif'] + $byStatus['kadaluarsa'];
        $rejected = $byStatus['ditolak'];
        $decided = $approved + $rejected;

        return [
            'total' => array_sum($byStatus),
            'pending' => $byStatus['pending'],
            'approved' => $approved,
            'rejected' => $rejected,
            'cancelled' => $byStatus['dibatalkan'],
            // Hanya pengajuan yang sudah diputuskan petugas (disetujui atau ditolak)
            'approval_rate' => $decided > 0 ? round($approved / $decided * 100, 1) : null,
            'borrowers' => $this->loans()->distinct()->count('user_id'),
            // Peminjaman sungguhan pada rentang ini (tanggal serah terima), bukan pengajuan
            'borrowed' => Loan::fulfilledBetween($this->from, $this->to)->count(),
            'by_status' => $byStatus,
        ];
    }

    /**
     * Jumlah pengajuan pada rentang sebelumnya dengan panjang yang sama.
     */
    public function previousTotal(): int
    {
        $previousFrom = $this->from->subDays($this->days());
        $previousTo = $this->from->subSecond();

        return Loan::whereBetween('requested_at', [$previousFrom, $previousTo])->count();
    }

    /**
     * Pengajuan per hari. Hari tanpa pengajuan tetap muncul dengan nilai 0.
     *
     * @return Collection<int, array{date: string, label: string, total: int}>
     */
    public function dailyTrend(): Collection
    {
        $perDay = $this->loans()
            ->selectRaw('DATE(requested_at) as day, COUNT(*) as total')
            ->groupByRaw('DATE(requested_at)')
            ->pluck('total', 'day');

        return collect(range(0, $this->days() - 1))->map(function (int $offset) use ($perDay) {
            $date = $this->from->startOfDay()->addDays($offset);

            return [
                'date' => $date->toDateString(),
                'label' => $date->translatedFormat('d M Y'),
                'total' => (int) ($perDay[$date->toDateString()] ?? 0),
            ];
        });
    }

    /**
     * Buku yang paling banyak diajukan pada rentang ini.
     *
     * @return Collection<int, Book>
     */
    public function popularBooks(int $limit = 10): Collection
    {
        // withTrashed: buku yang sudah dihapus tetap muncul, karena peminjamannya benar-benar terjadi
        return Book::withTrashed()
            ->with('category:id,name')
            ->whereHas('loans', fn (Builder $loans) => $this->within($loans))
            ->withCount([
                'loans as requests_count' => fn (Builder $loans) => $this->within($loans),
                'loans as approved_count' => fn (Builder $loans) => $this->within($loans)
                    ->whereIn('status', self::APPROVED_STATUSES),
            ])
            ->orderByDesc('requests_count')
            ->orderBy('title')
            ->limit($limit)
            ->get();
    }

    /**
     * Pengajuan per kategori buku.
     *
     * @return Collection<int, Category>
     */
    public function byCategory(int $limit = 8): Collection
    {
        return Category::query()
            ->whereHas('loans', fn (Builder $loans) => $this->within($loans))
            ->withCount([
                'loans as requests_count' => fn (Builder $loans) => $this->within($loans),
                'loans as approved_count' => fn (Builder $loans) => $this->within($loans)
                    ->whereIn('loans.status', self::APPROVED_STATUSES),
            ])
            ->orderByDesc('requests_count')
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Pengajuan per hari dalam seminggu (1 = Senin ... 7 = Minggu) dan per jam (0 sampai 23).
     * Dihitung di PHP supaya sama di PostgreSQL maupun SQLite.
     *
     * @return array{weekdays: array<int, int>, hours: array<int, int>}
     */
    public function timePatterns(): array
    {
        $weekdays = array_fill(1, 7, 0);
        $hours = array_fill(0, 24, 0);

        foreach ($this->loans()->pluck('requested_at') as $value) {
            $time = CarbonImmutable::parse((string) $value);
            $weekdays[$time->dayOfWeekIso]++;
            $hours[$time->hour]++;
        }

        return ['weekdays' => $weekdays, 'hours' => $hours];
    }

    /**
     * Kualitas layanan: kecepatan persetujuan, antrean tertua, dan berapa banyak
     * peminjaman yang sudah berakhir.
     *
     * @return array{approval_median_minutes: int|null, approval_average_minutes: int|null, oldest_pending: CarbonImmutable|null, finished_rate: float|null, durations: array<int, int>}
     */
    public function service(): array
    {
        $waits = $this->loans()
            ->whereIn('status', self::APPROVED_STATUSES)
            ->whereNotNull('approved_at')
            ->get(['requested_at', 'approved_at'])
            ->map(fn (Loan $loan) => (int) abs(
                $this->time($loan, 'requested_at')->diffInMinutes($this->time($loan, 'approved_at'))
            ))
            ->sort()
            ->values();

        $count = $waits->count();
        $median = null;

        if ($count > 0) {
            $middle = intdiv($count, 2);
            $median = $count % 2 === 1
                ? $waits[$middle]
                : (int) round(($waits[$middle - 1] + $waits[$middle]) / 2);
        }

        $approved = $this->loans()->whereIn('status', self::APPROVED_STATUSES)->count();
        $finished = $this->loans()->where('status', 'kadaluarsa')->count();

        $oldestPending = Loan::where('status', 'pending')->min('requested_at');

        return [
            'approval_median_minutes' => $median,
            'approval_average_minutes' => $count > 0 ? (int) round($waits->sum() / $count) : null,
            // Antrean saat ini, tidak terikat rentang tanggal
            'oldest_pending' => $oldestPending ? CarbonImmutable::parse((string) $oldestPending) : null,
            'finished_rate' => $approved > 0 ? round($finished / $approved * 100, 1) : null,
            'durations' => $this->loans()
                ->whereIn('status', self::APPROVED_STATUSES)
                ->whereNotNull('duration_days')
                ->selectRaw('duration_days, COUNT(*) as total')
                ->groupBy('duration_days')
                ->orderBy('duration_days')
                ->pluck('total', 'duration_days')
                ->map(fn ($total) => (int) $total)
                ->all(),
        ];
    }

    /**
     * Pemakaian eksemplar. "usable", "free", dan "in_use_rate" adalah kondisi saat ini;
     * "period_utilization" adalah persentase waktu eksemplar terpakai selama rentang ini,
     * dihitung dari jumlah eksemplar layak pinjam saat ini.
     *
     * @return array{usable: int, free: int, on_loan: int, in_use_rate: float|null, period_utilization: float|null}
     */
    public function stock(): array
    {
        $usable = BookItem::usable()->count();
        $free = BookItem::free()->count();
        $onLoan = $usable - $free;

        $usedSeconds = Loan::whereIn('status', self::APPROVED_STATUSES)
            ->whereNotNull('approved_at')
            ->whereNotNull('expires_at')
            ->where('approved_at', '<=', $this->to)
            ->where('expires_at', '>=', $this->from)
            ->get(['approved_at', 'expires_at'])
            ->sum(function (Loan $loan) {
                $start = max($this->time($loan, 'approved_at')->getTimestamp(), $this->from->getTimestamp());
                $end = min($this->time($loan, 'expires_at')->getTimestamp(), $this->to->getTimestamp());

                return max(0, $end - $start);
            });

        $capacity = $usable * ($this->to->getTimestamp() - $this->from->getTimestamp());

        return [
            'usable' => $usable,
            'free' => $free,
            'on_loan' => $onLoan,
            'in_use_rate' => $usable > 0 ? round($onLoan / $usable * 100, 1) : null,
            'period_utilization' => $capacity > 0 ? round(min(100, $usedSeconds / $capacity * 100), 1) : null,
        ];
    }

    /**
     * Ringkasan kondisi dan status semua eksemplar saat ini (bukan per periode). Eksemplar yang
     * sudah dihapus tidak dihitung. Persentase dihitung dari seluruh eksemplar; null kalau belum ada eksemplar.
     * "attention" adalah eksemplar yang rusak ringan atau rusak berat.
     *
     * @return array{total: int, conditions: array<string, array{count: int, percent: float|null}>, statuses: array<string, array{count: int, percent: float|null}>, attention: int}
     */
    public function itemConditions(): array
    {
        $total = BookItem::count();

        // select() memakai tanda kutip kolom otomatis; "condition" adalah kata khusus di MySQL
        $byCondition = BookItem::query()->select('condition')->selectRaw('COUNT(*) as total')
            ->groupBy('condition')->pluck('total', 'condition');
        $byStatus = BookItem::query()->select('status')->selectRaw('COUNT(*) as total')
            ->groupBy('status')->pluck('total', 'status');

        $share = fn (int $count): array => [
            'count' => $count,
            'percent' => $total > 0 ? round($count / $total * 100, 1) : null,
        ];

        $conditions = [];
        foreach (BookItem::CONDITIONS as $condition) {
            $conditions[$condition] = $share((int) ($byCondition[$condition] ?? 0));
        }

        $statuses = [];
        foreach (BookItem::STATUSES as $status) {
            $statuses[$status] = $share((int) ($byStatus[$status] ?? 0));
        }

        return [
            'total' => $total,
            'conditions' => $conditions,
            'statuses' => $statuses,
            'attention' => $conditions['rusak_ringan']['count'] + $conditions['rusak_berat']['count'],
        ];
    }

    /**
     * Buku yang masih punya pengajuan menunggu tetapi tidak ada eksemplar bebas.
     *
     * @return Collection<int, Book>
     */
    public function waitingForStock(int $limit = 10): Collection
    {
        // Buku digital murni tidak pernah kehabisan stok
        return Book::query()
            ->where('type', '!=', 'digital')
            ->withStock()
            ->withCount(['loans as pending_count' => fn (Builder $loans) => $loans->where('status', 'pending')])
            ->whereHas('loans', fn (Builder $loans) => $loans->where('status', 'pending'))
            ->get()
            ->filter(fn (Book $book) => $book->availableCount() < 1)
            ->sortByDesc('pending_count')
            ->take($limit)
            ->values();
    }

    /**
     * Ubah menit menjadi teks singkat, misalnya "1 jam 5 mnt" atau "1 hari 1 jam".
     */
    public static function formatMinutes(?int $minutes): string
    {
        if ($minutes === null) {
            return '—';
        }

        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $rest = $minutes % 60;

        $parts = array_filter([
            $days > 0 ? "{$days} hari" : null,
            $hours > 0 ? "{$hours} jam" : null,
            $rest > 0 || $minutes === 0 ? "{$rest} mnt" : null,
        ]);

        return implode(' ', array_slice($parts, 0, 2));
    }

    /**
     * Waktu mentah dari database (bukan hasil cast), supaya aman untuk kolom yang boleh kosong.
     */
    private function time(Loan $loan, string $column): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $loan->getRawOriginal($column));
    }

    /**
     * @return Builder<Loan>
     */
    private function loans(): Builder
    {
        return $this->within(Loan::query());
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function within(Builder $query): Builder
    {
        return $query->whereBetween('requested_at', [$this->from, $this->to]);
    }
}
