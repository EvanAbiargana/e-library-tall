<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $requested_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $handed_over_at
 * @property Carbon|null $returned_at
 */
class Loan extends Model
{
    /** @use HasFactory<LoanFactory> */
    use HasFactory;

    public const STATUSES = ['pending', 'aktif', 'kadaluarsa', 'ditolak', 'dibatalkan'];

    /**
     * Ekspresi SQL untuk tanggal peminjaman sungguhan: saat buku fisik diserahkan,
     * atau saat buku digital disetujui (buku digital tidak punya serah terima).
     */
    public const BORROWED_AT = 'COALESCE(loans.handed_over_at, loans.approved_at)';

    protected $fillable = ['user_id', 'book_id', 'book_item_id', 'status', 'duration_days', 'approved_by', 'requested_at', 'approved_at', 'expires_at', 'handed_over_at', 'handed_over_by', 'returned_at', 'returned_by'];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'expires_at' => 'datetime',
            'handed_over_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Book, $this>
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class)->withTrashed();
    }

    /**
     * @return BelongsTo<BookItem, $this>
     */
    public function bookItem(): BelongsTo
    {
        return $this->belongsTo(BookItem::class)->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /**
     * Setujui pengajuan dan ambil satu eksemplar yang bebas (buku digital murni tidak
     * memakai eksemplar). Panggil di dalam DB::transaction(). Mengembalikan false
     * (tanpa mengubah apa pun) kalau stok habis.
     */
    public function approve(User $petugas, int $days): bool
    {
        $item = null;

        if ($this->book->hasPhysical()) {
            $item = $this->book->claimFreeItem();

            if (! $item) {
                return false;
            }
        }

        $this->update([
            'status' => 'aktif', 'book_item_id' => $item?->id, 'duration_days' => $days,
            'approved_by' => $petugas->id, 'approved_at' => now(), 'expires_at' => now()->addDays($days),
        ]);
        $this->setRelation('bookItem', $item);

        return true;
    }

    /**
     * Peminjaman yang sedang memegang eksemplar: aktif dan belum lewat batas waktu.
     *
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('loans.status', 'aktif')->where(
            fn (Builder $running) => $running->where('loans.expires_at', '>', now())
                // Buku fisik yang sudah diserahkan tetap memegang eksemplar sampai dikembalikan, juga saat terlambat
                ->orWhere(fn (Builder $held) => $held->whereNotNull('loans.handed_over_at')->whereNull('loans.returned_at'))
        );
    }

    /**
     * Sudah disetujui dan eksemplarnya disiapkan, tetapi belum diambil anggota.
     *
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeReserved(Builder $query): Builder
    {
        return $query->where('loans.status', 'aktif')
            ->whereNotNull('loans.book_item_id')
            ->whereNull('loans.handed_over_at')
            ->where('loans.expires_at', '>', now());
    }

    /**
     * Buku fisik sudah diserahkan ke anggota dan belum dikembalikan (termasuk yang terlambat).
     *
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeBorrowed(Builder $query): Builder
    {
        return $query->where('loans.status', 'aktif')
            ->whereNotNull('loans.handed_over_at')
            ->whereNull('loans.returned_at');
    }

    /**
     * Peminjaman yang benar-benar terjadi, bukan sekadar pengajuan. Syaratnya disetujui
     * (aktif atau kadaluarsa) dan, untuk buku fisik, sudah diserahkan ke anggota.
     * Pengajuan yang ditolak, dibatalkan, masih menunggu, atau disiapkan tetapi tidak
     * pernah diambil tidak dihitung. Buku tanpa eksemplar (digital) dihitung sejak disetujui.
     *
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeFulfilled(Builder $query): Builder
    {
        return $query->whereIn('loans.status', ['aktif', 'kadaluarsa'])
            ->where(fn (Builder $loan) => $loan->whereNull('loans.book_item_id')
                ->orWhereNotNull('loans.handed_over_at'));
    }

    /**
     * Peminjaman sungguhan yang terjadi di antara dua waktu (lihat BORROWED_AT).
     *
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeFulfilledBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->fulfilled()->whereRaw(self::BORROWED_AT.' BETWEEN ? AND ?', [$from, $to]);
    }

    public static function expireOverdue(): int
    {
        // Buku fisik yang sudah diserahkan tidak otomatis berakhir: eksemplarnya baru bebas setelah dikembalikan
        return static::where('status', 'aktif')
            ->where('expires_at', '<', now())
            ->whereNull('handed_over_at')
            ->update(['status' => 'kadaluarsa']);
    }

    public function isReserved(): bool
    {
        return $this->status === 'aktif'
            && $this->book_item_id !== null
            && $this->handed_over_at === null
            && (bool) $this->expires_at?->isFuture();
    }

    public function isBorrowed(): bool
    {
        return $this->status === 'aktif' && $this->handed_over_at !== null && $this->returned_at === null;
    }

    public function isOverdue(): bool
    {
        return $this->isBorrowed() && (bool) $this->expires_at?->isPast();
    }

    /**
     * Berapa hari terlambat (dibulatkan ke atas, minimal 1) untuk buku fisik yang belum dikembalikan.
     */
    public function daysLate(): int
    {
        if (! $this->isOverdue() || $this->expires_at === null) {
            return 0;
        }

        return max(1, (int) ceil($this->expires_at->diffInHours(now(), true) / 24));
    }

    /**
     * Tahap peminjaman buku fisik: reserved, borrowed, overdue, returned. Null kalau bukan peminjaman fisik.
     */
    public function physicalStage(): ?string
    {
        if ($this->book_item_id === null) {
            return null;
        }

        return match (true) {
            $this->returned_at !== null => 'returned',
            $this->isOverdue() => 'overdue',
            $this->isBorrowed() => 'borrowed',
            $this->isReserved() => 'reserved',
            default => null,
        };
    }

    public function isReadable(): bool
    {
        return $this->status === 'aktif' && (bool) $this->expires_at?->isFuture();
    }

    public function scopeFilterReport(Builder $query, ?string $status, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($status, fn ($q) => $q->where('loans.status', $status))
            ->when($from, fn ($q) => $q->whereDate('loans.requested_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('loans.requested_at', '<=', $to));
    }
}
