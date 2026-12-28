<?php

namespace App\Models;

use App\Support\LibrarySettings;
use Carbon\CarbonInterface;
use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * @property Carbon|null $requested_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $handed_over_at
 * @property Carbon|null $returned_at
 * @property CarbonInterface|null $pickup_deadline
 * @property Carbon|null $lost_at
 * @property Carbon|null $fine_paid_at
 * @property Carbon|null $last_reminded_at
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

    /** Ekspresi SQL untuk total denda satu peminjaman (terlambat + rusak + hilang). */
    public const FINE_SQL = 'loans.fine_late + loans.fine_damage + loans.fine_lost';

    protected $fillable = ['renew_count', 'pickup_deadline', 'format', 'user_id', 'book_id', 'book_item_id', 'status', 'duration_days', 'approved_by', 'requested_at', 'approved_at', 'expires_at', 'handed_over_at', 'handed_over_by', 'returned_at', 'returned_by', 'lost_at', 'fine_late', 'fine_damage', 'fine_lost', 'fine_paid_at', 'fine_paid_by', 'last_reminded_at'];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'pickup_deadline' => 'datetime',
            'expires_at' => 'datetime',
            'handed_over_at' => 'datetime',
            'returned_at' => 'datetime',
            'lost_at' => 'datetime',
            'fine_late' => 'integer',
            'fine_damage' => 'integer',
            'fine_lost' => 'integer',
            'fine_paid_at' => 'datetime',
            'last_reminded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Format yang tidak disebut mengikuti jenis bukunya
        static::creating(function (Loan $loan) {
            if (! $loan->getAttribute('format')) {
                $type = Book::withTrashed()->whereKey($loan->book_id)->value('type');
                $loan->format = $loan->book_item_id === null && $type === 'digital' ? 'digital' : 'fisik';
            }
        });

        // Batas ambil dihitung setiap kali pinjaman fisik menjadi aktif dan bukunya belum diserahkan
        static::saving(function (Loan $loan) {
            if ($loan->isDirty('status') && $loan->status === 'aktif' && $loan->book_item_id !== null
                && $loan->handed_over_at === null && ! $loan->isDirty('pickup_deadline')) {
                $loan->pickup_deadline = LibrarySettings::addOpenDays(now(), (int) config('library.pickup_days'));
            }
        });

        // Eksemplar harus milik buku yang dipinjam. Database tidak bisa menjaga ini dengan
        // foreign key biasa, jadi dicek di sini setiap kali eksemplarnya dipasang atau diganti.
        static::saving(function (Loan $loan) {
            if ($loan->book_item_id === null || ! ($loan->isDirty('book_item_id') || $loan->isDirty('book_id'))) {
                return;
            }

            $itemBookId = BookItem::withTrashed()->whereKey($loan->book_item_id)->value('book_id');

            if ($itemBookId === null || (int) $itemBookId !== (int) $loan->book_id) {
                throw new InvalidArgumentException('Eksemplar peminjaman harus milik buku yang dipinjam.');
            }
        });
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

        if ($this->format === 'digital') {
            if (! $this->book->claimDigitalSlot()) {
                return false;
            }
        } else {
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
            fn (Builder $running) => $running->where(fn (Builder $valid) => $valid->where('loans.expires_at', '>', now())
                ->where(fn (Builder $pickup) => $pickup->whereNull('loans.pickup_deadline')
                    ->orWhereNotNull('loans.handed_over_at')
                    ->orWhere('loans.pickup_deadline', '>', now())))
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
            ->where('loans.expires_at', '>', now())
            ->where(fn (Builder $pickup) => $pickup->whereNull('loans.pickup_deadline')
                ->orWhere('loans.pickup_deadline', '>', now()));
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
        // Tidak diambil sampai batasnya: akses berakhir sekarang dan eksemplarnya bebas
        $missed = static::where('status', 'aktif')
            ->whereNull('handed_over_at')
            ->where('pickup_deadline', '<', now())
            ->update(['status' => 'kadaluarsa', 'expires_at' => now()]);

        return $missed + static::where('status', 'aktif')
            ->where('expires_at', '<', now())
            ->whereNull('handed_over_at')
            ->update(['status' => 'kadaluarsa']);
    }

    public function isReserved(): bool
    {
        return $this->status === 'aktif'
            && $this->book_item_id !== null
            && $this->handed_over_at === null
            && (bool) $this->expires_at?->isFuture()
            && ! $this->pickup_deadline?->isPast();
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
     * Denda keterlambatan: hari terlambat (dibulatkan ke atas) x tarif per hari.
     * Dihitung dari jatuh tempo sampai waktu pengembalian (atau sekarang kalau belum dikembalikan).
     */
    public function lateFineAt(?CarbonInterface $returnedAt = null): int
    {
        $returnedAt ??= now();

        if ($this->book_item_id === null || $this->expires_at === null || ! $returnedAt->greaterThan($this->expires_at)) {
            return 0;
        }

        $days = max(1, (int) ceil($this->expires_at->diffInHours($returnedAt, true) / 24));

        // Hari libur yang jatuh dalam masa terlambat tidak didenda
        $holidays = collect(range(1, $days))
            ->filter(fn (int $n) => LibrarySettings::isHoliday($this->expires_at->copy()->addDays($n)))
            ->count();

        return ($days - $holidays) * (int) config('library.fine.late_per_day');
    }

    /**
     * Denda kerusakan: hanya selisih tarif kondisi baru dikurangi tarif kondisi sebelumnya,
     * jadi eksemplar yang sudah rusak sebelum dipinjam tidak didendakan lagi.
     */
    public static function damageFine(string $before, string $after): int
    {
        $rates = (array) config('library.fine.damage');

        return max(0, (int) ($rates[$after] ?? 0) - (int) ($rates[$before] ?? 0));
    }

    /**
     * Peminjaman yang punya denda (sudah dikembalikan dan total denda lebih dari nol).
     *
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeWithFine(Builder $query): Builder
    {
        return $query->whereNotNull('loans.returned_at')->whereRaw('('.self::FINE_SQL.') > 0');
    }

    public function totalFine(): int
    {
        return $this->fine_late + $this->fine_damage + $this->fine_lost;
    }

    public function isLost(): bool
    {
        return $this->lost_at !== null;
    }

    /**
     * Denda buku hilang: biaya penggantian. Memakai harga beli per eksemplar dari batch kalau ada,
     * kalau tidak memakai tarif tetap di config.
     */
    public static function lostFine(?BookItem $item): int
    {
        $price = $item?->batch?->unit_price;

        return $price !== null && $price > 0 ? (int) $price : (int) config('library.fine.lost');
    }

    public function hasUnpaidFine(): bool
    {
        return $this->totalFine() > 0 && $this->fine_paid_at === null;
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
            $this->lost_at !== null => 'lost',
            $this->returned_at !== null => 'returned',
            $this->isOverdue() => 'overdue',
            $this->isBorrowed() => 'borrowed',
            $this->isReserved() => 'reserved',
            default => null,
        };
    }

    /**
     * Bisa diperpanjang: sedang dipegang/dibaca, belum terlambat, jatah masih ada,
     * tidak ada yang mengantre, dan anggota tidak punya tunggakan.
     */
    public function canRenew(): bool
    {
        return ($this->isBorrowed() || $this->isReadable())
            && (bool) $this->expires_at?->isFuture()
            && (int) $this->renew_count < (int) config('library.max_renewals')
            && ! Reservation::query()->where('book_id', $this->book_id)->where('format', $this->format)->exists()
            && ! $this->user?->hasOverdueLoan()
            && (int) $this->user?->unpaidFineTotal() === 0;
    }

    public function isReadable(): bool
    {
        return $this->format === 'digital' && $this->status === 'aktif' && (bool) $this->expires_at?->isFuture();
    }

    public function scopeFilterReport(Builder $query, ?string $status, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($status, fn ($q) => $q->where('loans.status', $status))
            ->when($from, fn ($q) => $q->whereDate('loans.requested_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('loans.requested_at', '<=', $to));
    }
}
