<?php

namespace App\Models;

use Database\Factories\BookItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BookItem extends Model
{
    /** @use HasFactory<BookItemFactory> */
    use HasFactory, SoftDeletes;

    public const STATUSES = ['tersedia', 'rusak', 'hilang'];

    public const CONDITIONS = ['baru', 'baik', 'rusak_ringan', 'rusak_berat'];

    protected $fillable = ['book_id', 'batch_id', 'code', 'status', 'condition', 'location', 'notes'];

    public static function conditionLabel(string $condition): string
    {
        return __(match ($condition) {
            'baru' => 'Baru',
            'baik' => 'Baik',
            'rusak_ringan' => 'Rusak ringan',
            'rusak_berat' => 'Rusak berat',
            default => $condition,
        });
    }

    protected static function booted(): void
    {
        // Setiap eksemplar baru langsung punya catatan pertama di riwayatnya
        static::created(function (BookItem $item) {
            $fresh = $item->fresh();

            $item->logs()->create([
                'user_id' => auth()->id(),
                'event' => 'created',
                'to_condition' => $fresh?->condition,
                'to_status' => $fresh?->status,
                'to_location' => $fresh?->location,
            ]);
        });
    }

    /**
     * @return HasMany<BookItemLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(BookItemLog::class);
    }

    /**
     * Simpan perubahan, lalu catat di riwayat kalau status, kondisi, atau lokasi berubah.
     * Pengembalian selalu dicatat, supaya terlihat siapa yang menerima dan kondisinya.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function applyChanges(array $attributes, string $event = 'updated', ?Loan $loan = null): void
    {
        $tracked = ['status', 'condition', 'location'];
        $before = $this->only($tracked);

        $this->update($attributes);

        $after = $this->only($tracked);

        if ($event !== 'returned' && $before === $after) {
            return;
        }

        $this->logs()->create([
            'user_id' => auth()->id(),
            'loan_id' => $loan?->id,
            'event' => $event,
            'from_condition' => $before['condition'],
            'to_condition' => $after['condition'],
            'from_status' => $before['status'],
            'to_status' => $after['status'],
            'from_location' => $before['location'],
            'to_location' => $after['location'],
        ]);
    }

    /**
     * @return BelongsTo<Book, $this>
     */
    public function book(): BelongsTo
    {
        // Riwayat eksemplar tetap menampilkan bukunya walau buku itu sudah dihapus
        return $this->belongsTo(Book::class)->withTrashed();
    }

    /**
     * @return BelongsTo<BookBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(BookBatch::class, 'batch_id');
    }

    /**
     * @return HasMany<Loan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * Eksemplar yang kondisinya layak dipinjam (belum tentu sedang bebas).
     *
     * @param  Builder<BookItem>  $query
     * @return Builder<BookItem>
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->where('status', 'tersedia');
    }

    /**
     * Eksemplar yang layak pinjam dan tidak sedang dipegang peminjaman berjalan.
     *
     * @param  Builder<BookItem>  $query
     * @return Builder<BookItem>
     */
    public function scopeFree(Builder $query): Builder
    {
        return $query->usable()->whereDoesntHave('loans', fn ($loans) => $loans->running());
    }
}
