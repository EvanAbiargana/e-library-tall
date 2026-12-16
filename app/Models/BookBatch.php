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

    protected $fillable = ['code', 'purchased_at', 'supplier', 'unit_price', 'notes'];

    protected function casts(): array
    {
        return ['purchased_at' => 'date', 'unit_price' => 'integer'];
    }

    /**
     * Total biaya batch: harga per eksemplar x jumlah eksemplar. Null kalau harganya belum diisi.
     * Memakai items_count kalau sudah dimuat (withCount), supaya tidak menghitung ulang.
     */
    public function totalPrice(): ?int
    {
        if ($this->unit_price === null) {
            return null;
        }

        $count = $this->getAttribute('items_count') ?? $this->items()->count();

        return $this->unit_price * (int) $count;
    }

    public static function formatRupiah(?int $amount): string
    {
        return $amount === null ? '—' : 'Rp '.number_format($amount, 0, ',', '.');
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
