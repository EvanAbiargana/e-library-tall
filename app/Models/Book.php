<?php

namespace App\Models;

use Database\Factories\BookFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property Carbon|null $deleted_at
 * @property-read int|null $usable_items_count  diisi oleh scope withStock()
 * @property-read int|null $free_items_count    diisi oleh scope withStock()
 * @property-read int|null $running_digital_count  diisi oleh scope withStock()
 */
class Book extends Model
{
    /** @use HasFactory<BookFactory> */
    use HasFactory, SoftDeletes;

    public const TYPES = ['fisik', 'digital', 'keduanya'];

    protected $fillable = ['ddc', 'call_number', 'digital_slots', 'category_id', 'title', 'author', 'isbn', 'type', 'publisher', 'year', 'description', 'cover', 'file_path', 'file_type'];

    protected static function booted(): void
    {
        // Buku yang dihapus membawa eksemplarnya (ikut ditandai terhapus), supaya stok dan
        // analitik tidak menghitung eksemplar buku yang sudah tidak ada di katalog.
        static::deleted(function (Book $book) {
            if (! $book->isForceDeleting()) {
                $book->items()->delete();
            }
        });

        // Saat dipulihkan, hanya eksemplar yang ikut terhapus bersama buku ini yang kembali.
        // Eksemplar yang dihapus sendiri sebelumnya (waktunya lebih awal) tetap terhapus.
        static::restoring(function (Book $book) {
            if ($book->deleted_at !== null) {
                $book->items()->onlyTrashed()->where('deleted_at', '>=', $book->deleted_at)->restore();
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * @return HasMany<BookItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BookItem::class);
    }

    /**
     * Tambah eksemplar baru dengan kode BK-<id buku>-<nomor urut>. Nomor urut
     * melanjutkan nomor tertinggi yang sudah ada, jadi kode tidak pernah dipakai ulang.
     * Kalau $batch diisi, semua eksemplar baru dicatat sebagai bagian dari batch itu.
     *
     * @return Collection<int, BookItem>
     */
    public function addItems(int $count, ?BookBatch $batch = null, ?string $location = null): Collection
    {
        // Eksemplar yang sudah terhapus tetap dihitung: kodenya tidak boleh dipakai ulang
        $number = (int) $this->items()->withTrashed()->pluck('code')
            ->map(fn (string $code) => (int) substr($code, (int) strrpos($code, '-') + 1))
            ->max();

        $created = new Collection;

        for ($i = 0; $i < $count; $i++) {
            do {
                $number++;
                $code = sprintf('BK-%05d-%02d', $this->id, $number);
            } while (BookItem::withTrashed()->where('code', $code)->exists());

            $created->push($this->items()->create(['code' => $code, 'batch_id' => $batch?->id, 'location' => $location]));
        }

        return $created;
    }

    /**
     * Hitung stok per buku: eksemplar layak pinjam dan peminjaman yang sedang berjalan.
     *
     * @param  Builder<Book>  $query
     * @return Builder<Book>
     */
    public function scopeWithStock(Builder $query): Builder
    {
        return $query->withCount([
            'items as usable_items_count' => fn ($q) => $q->usable(),
            'items as free_items_count' => fn ($q) => $q->free(),
            'loans as running_digital_count' => fn ($q) => $q->running()->where('loans.format', 'digital'),
        ]);
    }

    public function availableCount(): int
    {
        return (int) $this->free_items_count;
    }

    public static function typeLabel(string $type): string
    {
        return __(match ($type) {
            'fisik' => 'Fisik',
            'digital' => 'Digital',
            'keduanya' => 'Fisik dan digital',
            default => $type,
        });
    }

    /**
     * Punya eksemplar fisik yang dipinjam (fisik atau keduanya).
     */
    public function hasPhysical(): bool
    {
        return $this->type !== 'digital';
    }

    /**
     * Punya file yang bisa dibaca online (digital atau keduanya).
     */
    public function hasDigital(): bool
    {
        return $this->type !== 'fisik';
    }

    /**
     * Sisa akses digital. Panggil lewat query yang memakai scopeWithStock().
     */
    public function freeDigitalSlots(): int
    {
        return max(0, (int) $this->digital_slots - (int) $this->running_digital_count);
    }

    /**
     * Apakah format ini bisa dipinjam sekarang. Panggil lewat query yang memakai scopeWithStock().
     */
    public function canBorrow(string $format): bool
    {
        return $format === 'digital'
            ? $this->hasDigital() && $this->freeDigitalSlots() > 0
            : $this->hasPhysical() && $this->availableCount() > 0;
    }

    public function isAvailable(): bool
    {
        return $this->canBorrow('fisik') || $this->canBorrow('digital');
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Kunci baris buku lalu cek slot digital. Panggil di dalam DB::transaction().
     */
    public function claimDigitalSlot(): bool
    {
        Loan::expireOverdue();
        $book = static::whereKey($this->id)->lockForUpdate()->first();

        return $book !== null && $book->hasDigital()
            && Loan::query()->running()->where('book_id', $book->id)->where('loans.format', 'digital')->count() < (int) $book->digital_slots;
    }

    public function claimFreeItem(): ?BookItem
    {
        // Reservasi yang kedaluwarsa dan belum diambil masih berstatus aktif sampai dirapikan.
        // Rapikan dulu supaya eksemplarnya bebas dan tidak bentrok dengan indeks satu peminjaman per eksemplar.
        Loan::expireOverdue();

        static::whereKey($this->id)->lockForUpdate()->first();

        return $this->items()->free()->orderBy('id')->lockForUpdate()->first();
    }
}
