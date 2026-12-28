<?php

namespace App\Models;

use App\Notifications\ReservationAvailable;
use App\Support\LibrarySettings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $user_id
 * @property int $book_id
 * @property string $format
 * @property CarbonInterface|null $hold_until
 */
class Reservation extends Model
{
    protected $fillable = ['user_id', 'book_id', 'format', 'hold_until'];

    protected function casts(): array
    {
        return ['hold_until' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Book, $this>
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * Stok bebas dikurangi pengajuan yang masih menunggu persetujuan.
     * $book harus dimuat lewat scope withStock().
     */
    private static function openSlots(Book $book, string $format): int
    {
        $free = $format === 'digital'
            ? ($book->hasDigital() ? $book->freeDigitalSlots() : 0)
            : ($book->hasPhysical() ? $book->availableCount() : 0);

        return $free - Loan::query()->where('book_id', $book->id)->where('format', $format)->where('status', 'pending')->count();
    }

    /**
     * Apakah antrean menghalangi anggota ini: jumlah orang di depannya sudah menghabiskan stok.
     */
    public static function blocks(Book $book, string $format, ?int $userId): bool
    {
        $queue = $book->reservations->where('format', $format)->sortBy('id')->values();

        if ($queue->isEmpty()) {
            return false;
        }

        $position = $queue->search(fn (Reservation $r) => $r->user_id === $userId);

        return ($position === false ? $queue->count() : $position) >= self::openSlots($book, $format);
    }

    /**
     * Hapus giliran yang hangus, lalu beri giliran (dan email) ke antrean terdepan.
     */
    public static function sync(): void
    {
        static::query()->where('hold_until', '<', now())->delete();

        foreach (static::query()->orderBy('id')->get()->groupBy(fn (Reservation $r) => $r->book_id.'|'.$r->format) as $queue) {
            $first = $queue->first();
            $book = Book::withStock()->find($first->book_id);

            if (! $book) {
                continue;
            }

            foreach ($queue->take(max(0, self::openSlots($book, $first->format))) as $reservation) {
                if ($reservation->hold_until !== null || ! $reservation->user) {
                    continue;
                }

                $reservation->update(['hold_until' => LibrarySettings::addOpenDays(now(), (int) config('library.pickup_days'))]);
                $reservation->user->notify(new ReservationAvailable($reservation));
            }
        }
    }
}
