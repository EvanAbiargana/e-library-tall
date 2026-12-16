<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aktivitas anggota (role "user") pada satu rentang tanggal: peminjaman, login, dan membaca.
 *
 * "Meminjam" berarti peminjaman sungguhan (lihat Loan::scopeFulfilled): buku fisik sudah
 * diserahkan atau buku digital sudah disetujui. Pengajuan yang ditolak, dibatalkan, atau
 * tidak pernah diambil tidak dihitung. Tanggalnya adalah tanggal serah terima (Loan::BORROWED_AT).
 */
class MemberActivity
{
    public const REGULAR_MIN_BORROWS = 3;

    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    public static function forPeriod(LoanAnalytics $analytics): self
    {
        return new self($analytics->from, $analytics->to);
    }

    /**
     * Gambaran anggota. "never_borrowed" tidak terikat rentang tanggal.
     *
     * @return array{total: int, new: int, borrowers: int, not_borrowing: int, never_borrowed: int, all_users: int, deactivated: int, engaged: int}
     */
    public function membership(): array
    {
        $total = $this->activeMembers()->count();
        $borrowers = $this->activeMembers()
            ->whereHas('loans', fn ($loans) => $loans->fulfilledBetween($this->from, $this->to))
            ->count();

        return [
            'total' => $total,
            'new' => $this->activeMembers()->whereBetween('created_at', [$this->from, $this->to])->count(),
            'borrowers' => $borrowers,
            'not_borrowing' => $total - $borrowers,
            'never_borrowed' => $this->activeMembers()
                ->whereDoesntHave('loans', fn ($loans) => $loans->fulfilled())
                ->count(),
            // Semua akun, apa pun perannya
            'all_users' => User::query()->count(),
            'deactivated' => User::query()->where('role', 'user')->where('is_active', false)->count(),
            // Anggota aktif yang meminjam ATAU login pada rentang ini
            'engaged' => $this->activeMembers()
                ->where(fn (Builder $member) => $member
                    ->whereHas('loans', fn ($loans) => $loans->fulfilledBetween($this->from, $this->to))
                    ->orWhereHas('activityLogs', fn (Builder $logs) => $this->between($logs, 'created_at')
                        ->where('activity', 'login')))
                ->count(),
        ];
    }

    /**
     * Anggota yang paling banyak meminjam pada rentang ini. "borrowed_count" adalah peminjaman
     * sungguhan, "requests_count" semua pengajuan pada rentang yang sama.
     *
     * @return Collection<int, User>
     */
    public function topBorrowers(int $limit = 10): Collection
    {
        return User::query()
            ->where('role', 'user')
            ->whereHas('loans', fn ($loans) => $loans->fulfilledBetween($this->from, $this->to))
            ->withCount([
                'loans as borrowed_count' => fn ($loans) => $loans->fulfilledBetween($this->from, $this->to),
                'loans as requests_count' => fn (Builder $loans) => $this->between($loans, 'requested_at'),
            ])
            ->orderByDesc('borrowed_count')
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Anggota aktif yang belum pernah meminjam sama sekali, terbaru dulu. Pengajuan yang
     * ditolak atau tidak pernah diambil tidak membuat anggota dianggap pernah meminjam.
     *
     * @return Collection<int, User>
     */
    public function neverBorrowed(int $limit = 10): Collection
    {
        return $this->activeMembers()
            ->whereDoesntHave('loans', fn ($loans) => $loans->fulfilled())
            ->orderByDesc('created_at')
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Golongan frekuensi satu anggota: regular, occasional, idle, atau never.
     */
    public function frequency(int $borrowed, bool $everBorrowed): string
    {
        return match (true) {
            ! $everBorrowed => 'never',
            $borrowed === 0 => 'idle',
            $borrowed >= self::REGULAR_MIN_BORROWS => 'regular',
            default => 'occasional',
        };
    }

    public static function frequencyLabel(string $frequency): string
    {
        return __(match ($frequency) {
            'regular' => 'Rutin',
            'occasional' => 'Jarang',
            'idle' => 'Tidak aktif',
            default => 'Belum pernah',
        });
    }

    /**
     * Riwayat pinjam setiap anggota aktif, dari peminjaman sungguhan. "last_borrowed_at" dan
     * "total" dihitung dari seluruh riwayat, "borrowed" hanya pada rentang ini. Yang paling lama
     * tidak meminjam tampil lebih dulu, yang belum pernah meminjam paling akhir.
     *
     * @return Collection<int, array{user: User, last_borrowed_at: CarbonImmutable|null, borrowed: int, total: int, frequency: string}>
     */
    public function memberHistory(): Collection
    {
        return $this->activeMembers()
            ->withMax(['loans as last_borrowed_at' => fn ($loans) => $loans->fulfilled()], DB::raw(Loan::BORROWED_AT))
            ->withCount([
                'loans' => fn ($loans) => $loans->fulfilled(),
                'loans as borrowed_count' => fn ($loans) => $loans->fulfilledBetween($this->from, $this->to),
            ])
            ->orderBy('name')
            ->get()
            ->map(function (User $user) {
                $last = $user->getAttribute('last_borrowed_at');
                $borrowed = (int) $user->getAttribute('borrowed_count');
                $total = (int) $user->getAttribute('loans_count');

                return [
                    'user' => $user,
                    'last_borrowed_at' => $last ? CarbonImmutable::parse((string) $last) : null,
                    'borrowed' => $borrowed,
                    'total' => $total,
                    'frequency' => $this->frequency($borrowed, $total > 0),
                ];
            })
            ->sortBy(fn (array $row) => $row['last_borrowed_at']?->getTimestamp() ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * @param  Collection<int, array{user: User, last_borrowed_at: CarbonImmutable|null, borrowed: int, total: int, frequency: string}>  $history
     * @return array{regular: int, occasional: int, idle: int, never: int}
     */
    public function frequencyCounts(Collection $history): array
    {
        $count = fn (string $frequency): int => $history->where('frequency', $frequency)->count();

        return [
            'regular' => $count('regular'),
            'occasional' => $count('occasional'),
            'idle' => $count('idle'),
            'never' => $count('never'),
        ];
    }

    /**
     * @return array{total: int, users: int, inactive_members: int}
     */
    public function logins(): array
    {
        $logins = fn () => ActivityLog::query()
            ->where('activity', 'login')
            ->whereBetween('created_at', [$this->from, $this->to]);

        return [
            'total' => $logins()->count(),
            'users' => $logins()->distinct()->count('user_id'),
            // Anggota aktif yang tidak login sama sekali pada rentang ini
            'inactive_members' => $this->activeMembers()
                ->whereDoesntHave('activityLogs', fn (Builder $logs) => $this->between($logs, 'created_at')
                    ->where('activity', 'login'))
                ->count(),
        ];
    }

    /**
     * @return array{sessions: int, readers: int}
     */
    public function reading(): array
    {
        return [
            'sessions' => $this->reads()->count(),
            'readers' => $this->reads()->distinct()->count('user_id'),
        ];
    }

    /**
     * Buku yang paling sering dibuka di pembaca.
     *
     * @return Collection<int, array{book: Book, reads: int, readers: int}>
     */
    public function topBooksRead(int $limit = 10): Collection
    {
        $rows = $this->reads()
            ->whereNotNull('book_id')
            ->selectRaw('book_id, COUNT(*) as read_count, COUNT(DISTINCT user_id) as reader_count')
            ->groupBy('book_id')
            ->orderByDesc('read_count')
            ->orderBy('book_id')
            ->limit($limit)
            ->get();

        $books = Book::withTrashed()->whereIn('id', $rows->pluck('book_id'))->get()->keyBy('id');

        /** @var Collection<int, array{book: Book, reads: int, readers: int}> $result */
        $result = new Collection;

        foreach ($rows as $row) {
            $book = $books->get($row->book_id);

            if ($book === null) {
                continue;
            }

            $result->push([
                'book' => $book,
                'reads' => (int) $row->getAttribute('read_count'),
                'readers' => (int) $row->getAttribute('reader_count'),
            ]);
        }

        return $result;
    }

    /**
     * Anggota yang paling sering membuka pembaca.
     *
     * @return Collection<int, array{user: User, reads: int, books: int}>
     */
    public function topReaders(int $limit = 10): Collection
    {
        $rows = $this->reads()
            ->whereNotNull('user_id')
            ->selectRaw('user_id, COUNT(*) as read_count, COUNT(DISTINCT book_id) as book_count')
            ->groupBy('user_id')
            ->orderByDesc('read_count')
            ->orderBy('user_id')
            ->limit($limit)
            ->get();

        $users = User::withTrashed()->whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');

        /** @var Collection<int, array{user: User, reads: int, books: int}> $result */
        $result = new Collection;

        foreach ($rows as $row) {
            $user = $users->get($row->user_id);

            if ($user === null) {
                continue;
            }

            $result->push([
                'user' => $user,
                'reads' => (int) $row->getAttribute('read_count'),
                'books' => (int) $row->getAttribute('book_count'),
            ]);
        }

        return $result;
    }

    /**
     * @return Builder<User>
     */
    private function activeMembers(): Builder
    {
        return User::query()->where('role', 'user')->where('is_active', true);
    }

    /**
     * @return Builder<ActivityLog>
     */
    private function reads(): Builder
    {
        return $this->between(ActivityLog::query(), 'created_at')->where('activity', 'read_book');
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function between(Builder $query, string $column): Builder
    {
        return $query->whereBetween($column, [$this->from, $this->to]);
    }
}
