<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Aktivitas anggota (role "user") pada satu rentang tanggal: peminjaman, login, dan membaca.
 */
class MemberActivity
{
    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    public static function forPeriod(LoanAnalytics $analytics): self
    {
        return new self($analytics->from, $analytics->to);
    }

    /**
     * Gambaran anggota aktif. "never_borrowed" tidak terikat rentang tanggal.
     *
     * @return array{total: int, new: int, borrowers: int, not_borrowing: int, never_borrowed: int}
     */
    public function membership(): array
    {
        $total = $this->activeMembers()->count();
        $borrowers = $this->activeMembers()
            ->whereHas('loans', fn (Builder $loans) => $this->between($loans, 'requested_at'))
            ->count();

        return [
            'total' => $total,
            'new' => $this->activeMembers()->whereBetween('created_at', [$this->from, $this->to])->count(),
            'borrowers' => $borrowers,
            'not_borrowing' => $total - $borrowers,
            'never_borrowed' => $this->activeMembers()->whereDoesntHave('loans')->count(),
        ];
    }

    /**
     * Anggota dengan pengajuan terbanyak pada rentang ini.
     *
     * @return Collection<int, User>
     */
    public function topBorrowers(int $limit = 10): Collection
    {
        return User::query()
            ->where('role', 'user')
            ->whereHas('loans', fn (Builder $loans) => $this->between($loans, 'requested_at'))
            ->withCount([
                'loans as requests_count' => fn (Builder $loans) => $this->between($loans, 'requested_at'),
                'loans as approved_count' => fn (Builder $loans) => $this->between($loans, 'requested_at')
                    ->whereIn('status', LoanAnalytics::APPROVED_STATUSES),
            ])
            ->orderByDesc('requests_count')
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Anggota aktif yang belum pernah mengajukan peminjaman sama sekali, terbaru dulu.
     *
     * @return Collection<int, User>
     */
    public function neverBorrowed(int $limit = 10): Collection
    {
        return $this->activeMembers()
            ->whereDoesntHave('loans')
            ->orderByDesc('created_at')
            ->orderBy('name')
            ->limit($limit)
            ->get();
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

        $books = Book::whereIn('id', $rows->pluck('book_id'))->get()->keyBy('id');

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

        $users = User::whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');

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
