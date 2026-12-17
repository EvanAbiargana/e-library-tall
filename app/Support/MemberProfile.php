<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Loan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Profil aktivitas satu anggota untuk halaman detail di analitik: riwayat pinjam, frekuensi,
 * login, membaca, dan denda. Aturan "meminjam" sama dengan MemberActivity (Loan::scopeFulfilled).
 */
final class MemberProfile
{
    public function __construct(
        public readonly User $member,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    /**
     * @return array{total: int, requests: int, in_period: int, first_borrowed_at: CarbonImmutable|null, last_borrowed_at: CarbonImmutable|null, frequency: string}
     */
    public function borrowing(): array
    {
        $loans = fn () => Loan::query()->where('loans.user_id', $this->member->id);

        $total = $loans()->fulfilled()->count();
        $inPeriod = $loans()->fulfilledBetween($this->from, $this->to)->count();
        $first = $loans()->fulfilled()->min(DB::raw(Loan::BORROWED_AT));
        $last = $loans()->fulfilled()->max(DB::raw(Loan::BORROWED_AT));

        return [
            'total' => $total,
            'requests' => $loans()->count(),
            'in_period' => $inPeriod,
            'first_borrowed_at' => $first ? CarbonImmutable::parse((string) $first) : null,
            'last_borrowed_at' => $last ? CarbonImmutable::parse((string) $last) : null,
            'frequency' => MemberActivity::forPeriod(new LoanAnalytics($this->from, $this->to))->frequency($inPeriod, $total > 0),
        ];
    }

    /**
     * Jumlah peminjaman sungguhan per bulan untuk $months bulan terakhir (bulan ini paling akhir).
     *
     * @return list<array{label: string, count: int}>
     */
    public function monthly(int $months = 12): array
    {
        $start = CarbonImmutable::now()->startOfMonth()->subMonths($months - 1);

        $perMonth = Loan::query()
            ->where('loans.user_id', $this->member->id)
            ->fulfilled()
            ->whereRaw(Loan::BORROWED_AT.' >= ?', [$start])
            ->selectRaw(Loan::BORROWED_AT.' as borrowed_at')
            ->get()
            ->countBy(fn (Loan $loan) => CarbonImmutable::parse((string) $loan->getAttribute('borrowed_at'))->format('Y-m'));

        $series = [];

        for ($i = 0; $i < $months; $i++) {
            $month = $start->addMonths($i);
            $series[] = ['label' => $month->translatedFormat('M Y'), 'count' => (int) ($perMonth[$month->format('Y-m')] ?? 0)];
        }

        return $series;
    }

    /**
     * @return array{logins: int, last_login_at: CarbonImmutable|null, reads: int, last_read_at: CarbonImmutable|null}
     */
    public function activity(): array
    {
        $logs = fn (string $activity) => ActivityLog::query()
            ->where('user_id', $this->member->id)->where('activity', $activity);

        $last = fn (string $activity) => ($at = $logs($activity)->max('created_at')) ? CarbonImmutable::parse((string) $at) : null;

        return [
            'logins' => $logs('login')->whereBetween('created_at', [$this->from, $this->to])->count(),
            'last_login_at' => $last('login'),
            'reads' => $logs('read_book')->whereBetween('created_at', [$this->from, $this->to])->count(),
            'last_read_at' => $last('read_book'),
        ];
    }

    /**
     * @return array{unpaid: int, paid: int}
     */
    public function fines(): array
    {
        $fines = fn () => Loan::withFine()->where('loans.user_id', $this->member->id);

        return [
            'unpaid' => (int) $fines()->whereNull('loans.fine_paid_at')->sum(DB::raw(Loan::FINE_SQL)),
            'paid' => (int) $fines()->whereNotNull('loans.fine_paid_at')->sum(DB::raw(Loan::FINE_SQL)),
        ];
    }

    /**
     * Kategori yang paling sering dipinjam anggota ini.
     *
     * @return list<array{name: string, total: int}>
     */
    public function topCategories(int $limit = 5): array
    {
        return array_values(Loan::query()
            ->where('loans.user_id', $this->member->id)
            ->fulfilled()
            ->join('books', 'books.id', '=', 'loans.book_id')
            ->leftJoin('categories', 'categories.id', '=', 'books.category_id')
            ->selectRaw('categories.name as category_name, COUNT(*) as total')
            ->groupBy('categories.name')
            ->orderByDesc('total')
            ->orderBy('category_name')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => (string) ($row->getAttribute('category_name') ?? __('Tanpa kategori')),
                'total' => (int) $row->getAttribute('total'),
            ])
            ->all());
    }
}
