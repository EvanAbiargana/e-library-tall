<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $fillable = ['user_id', 'book_id', 'activity', 'description'];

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

    public static function record(string $activity, ?string $description = null, ?int $bookId = null): void
    {
        static::create([
            'user_id' => auth()->id(),
            'book_id' => $bookId,
            'activity' => $activity,
            'description' => $description,
        ]);
    }
}
