<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $scanned_at
 */
class StockOpnameItem extends Model
{
    protected $fillable = ['stock_opname_id', 'book_item_id', 'expected', 'scanned_at', 'scanned_by', 'result'];

    protected function casts(): array
    {
        return ['expected' => 'boolean', 'scanned_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<StockOpname, $this>
     */
    public function opname(): BelongsTo
    {
        return $this->belongsTo(StockOpname::class, 'stock_opname_id');
    }

    /**
     * @return BelongsTo<BookItem, $this>
     */
    public function bookItem(): BelongsTo
    {
        return $this->belongsTo(BookItem::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function scanner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by')->withTrashed();
    }
}
