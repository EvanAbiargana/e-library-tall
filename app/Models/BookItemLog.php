<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu catatan perubahan status atau kondisi sebuah eksemplar.
 */
class BookItemLog extends Model
{
    // Catatan riwayat tidak pernah diubah, jadi hanya ada created_at
    public const UPDATED_AT = null;

    protected $fillable = [
        'book_item_id', 'user_id', 'loan_id', 'event',
        'from_condition', 'to_condition', 'from_status', 'to_status',
        'from_location', 'to_location',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public static function eventLabel(string $event): string
    {
        return __(match ($event) {
            'created' => 'Eksemplar ditambahkan',
            'returned' => 'Dikembalikan',
            'lost' => 'Dilaporkan hilang',
            'opname' => 'Tidak ditemukan saat stock opname',
            default => 'Diubah admin',
        });
    }

    /**
     * Baris teks yang menjelaskan apa yang berubah pada catatan ini.
     *
     * @return list<string>
     */
    public function changes(): array
    {
        $condition = fn (?string $value): string => BookItem::conditionLabel((string) $value);

        if ($this->event === 'created') {
            $lines = [
                __('Kondisi awal').': '.$condition($this->to_condition),
                __('Status awal').': '.ucfirst((string) $this->to_status),
            ];

            if ($this->to_location !== null) {
                $lines[] = __('Lokasi awal').': '.$this->to_location;
            }

            return $lines;
        }

        $lines = [];

        if ($this->from_condition !== $this->to_condition) {
            $lines[] = __('Kondisi').': '.$condition($this->from_condition).' → '.$condition($this->to_condition);
        }

        if ($this->from_status !== $this->to_status) {
            $lines[] = __('Status').': '.ucfirst((string) $this->from_status).' → '.ucfirst((string) $this->to_status);
        }

        if ($this->from_location !== $this->to_location) {
            $lines[] = __('Lokasi').': '.($this->from_location ?? '—').' → '.($this->to_location ?? '—');
        }

        // Pengembalian tanpa perubahan tetap dicatat
        return $lines === [] ? [__('Kondisi tetap').': '.$condition($this->to_condition)] : $lines;
    }

    /**
     * @return BelongsTo<BookItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(BookItem::class, 'book_item_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
