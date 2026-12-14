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

    protected $fillable = ['book_id', 'code', 'status', 'notes'];

    /**
     * @return BelongsTo<Book, $this>
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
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
