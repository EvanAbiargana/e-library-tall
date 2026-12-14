<?php

namespace App\Models;

use Database\Factories\BookItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookItem extends Model
{
    /** @use HasFactory<BookItemFactory> */
    use HasFactory;

    public const STATUSES = ['tersedia', 'rusak', 'hilang'];

    public const CONDITIONS = ['baru', 'baik', 'rusak_ringan', 'rusak_berat'];

    protected $fillable = ['book_id', 'batch_id', 'code', 'status', 'condition', 'notes'];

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

    /**
     * @return BelongsTo<Book, $this>
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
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
