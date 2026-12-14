<?php

namespace App\Models;

use Database\Factories\BookBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu kali pembelian buku. Satu batch boleh berisi eksemplar dari beberapa judul.
 */
class BookBatch extends Model
{
    /** @use HasFactory<BookBatchFactory> */
    use HasFactory;

    protected $fillable = ['code', 'purchased_at', 'notes'];

    protected function casts(): array
    {
        return ['purchased_at' => 'date'];
    }

    /**
     * @return HasMany<BookItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BookItem::class, 'batch_id');
    }

    /**
     * Kode batch berikutnya, misalnya BATCH-001.
     */
    public static function nextCode(): string
    {
        return sprintf('BATCH-%03d', (int) static::max('id') + 1);
    }
}
