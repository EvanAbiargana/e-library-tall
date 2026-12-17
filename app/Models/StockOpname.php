<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Satu sesi pencocokan stok: daftar eksemplar yang seharusnya ada difoto saat sesi dimulai,
 * lalu petugas memindai barcode eksemplar yang ditemukan di rak.
 *
 * Hasil tiap eksemplar:
 * - found: ada di daftar dan sudah dipindai
 * - on_loan: belum dipindai, tetapi sedang dipinjam anggota (wajar tidak ada di rak)
 * - missing: belum dipindai dan tidak sedang dipinjam
 * - unexpected: dipindai padahal tidak ada di daftar awal
 *
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 */
class StockOpname extends Model
{
    public const RESULTS = ['found', 'on_loan', 'missing', 'unexpected'];

    protected $fillable = ['title', 'location', 'status', 'notes', 'started_by', 'started_at', 'finished_by', 'finished_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public static function resultLabel(string $result): string
    {
        return __(match ($result) {
            'found' => 'Ditemukan',
            'on_loan' => 'Sedang dipinjam',
            'missing' => 'Belum ditemukan',
            'unexpected' => 'Di luar daftar',
            default => $result,
        });
    }

    /**
     * @return HasMany<StockOpnameItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StockOpnameItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function finisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finished_by')->withTrashed();
    }

    public function isRunning(): bool
    {
        return $this->status === 'berjalan';
    }

    /**
     * @param  Builder<StockOpname>  $query
     * @return Builder<StockOpname>
     */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('status', 'berjalan');
    }

    /**
     * Foto daftar eksemplar yang seharusnya ada: eksemplar yang masih ada di katalog dan belum
     * berstatus hilang, dibatasi ke satu lokasi kalau diisi.
     *
     * @return int jumlah eksemplar dalam daftar
     */
    public function snapshot(): int
    {
        $count = 0;

        BookItem::query()
            ->whereIn('status', ['tersedia', 'rusak'])
            ->when($this->location !== null, fn ($q) => $q->where('location', $this->location))
            ->select('id')
            ->chunkById(500, function ($items) use (&$count) {
                $now = now();

                $this->items()->insert($items->map(fn (BookItem $item) => [
                    'stock_opname_id' => $this->id,
                    'book_item_id' => $item->id,
                    'expected' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());

                $count += $items->count();
            });

        return $count;
    }

    /**
     * Baris menurut hasilnya. Selagi berjalan, hasil dihitung langsung dari keadaan sekarang;
     * setelah selesai, memakai hasil yang sudah dibekukan.
     *
     * @return Builder<StockOpnameItem>
     */
    public function rowsFor(string $result): Builder
    {
        $rows = StockOpnameItem::query()->where('stock_opname_items.stock_opname_id', $this->id);

        if (! $this->isRunning()) {
            return $rows->where('stock_opname_items.result', $result);
        }

        $held = self::heldLoans(...);

        return match ($result) {
            'found' => $rows->where('expected', true)->whereNotNull('scanned_at'),
            'unexpected' => $rows->where('expected', false),
            'on_loan' => $rows->where('expected', true)->whereNull('scanned_at')
                ->whereHas('bookItem.loans', $held),
            default => $rows->where('expected', true)->whereNull('scanned_at')
                ->whereDoesntHave('bookItem.loans', $held),
        };
    }

    /**
     * @param  Builder<Loan>  $loans
     * @return Builder<Loan>
     */
    private static function heldLoans(Builder $loans): Builder
    {
        return $loans->running();
    }

    /**
     * @return array{expected: int, found: int, on_loan: int, missing: int, unexpected: int}
     */
    public function counts(): array
    {
        $counts = ['expected' => $this->items()->where('expected', true)->count()];

        foreach (self::RESULTS as $result) {
            $counts[$result] = $this->rowsFor($result)->count();
        }

        return $counts;
    }

    /**
     * Tutup sesi: bekukan hasil tiap baris. Kalau $markMissing, eksemplar yang belum ditemukan
     * dan tidak sedang dipinjam ditandai hilang.
     *
     * @return array{found: int, on_loan: int, missing: int, unexpected: int, marked_lost: int}
     */
    public function finish(User $by, bool $markMissing): array
    {
        return DB::transaction(function () use ($by, $markMissing) {
            $summary = ['marked_lost' => 0];

            foreach (self::RESULTS as $result) {
                $summary[$result] = 0;
            }

            // Hasil dihitung selagi sesi masih berjalan, lalu dibekukan satu per satu
            foreach (self::RESULTS as $result) {
                $ids = $this->rowsFor($result)->pluck('stock_opname_items.id');
                $summary[$result] = $ids->count();

                foreach ($ids->chunk(500) as $chunk) {
                    StockOpnameItem::whereIn('id', $chunk)->update(['result' => $result]);
                }
            }

            if ($markMissing) {
                $missing = StockOpnameItem::with('bookItem')
                    ->where('stock_opname_id', $this->id)->where('result', 'missing')->get();

                foreach ($missing as $row) {
                    $item = $row->bookItem;

                    if ($item && $item->status !== 'hilang') {
                        $item->applyChanges(['status' => 'hilang'], 'opname');
                        $summary['marked_lost']++;
                    }
                }
            }

            $this->update(['status' => 'selesai', 'finished_at' => now(), 'finished_by' => $by->id]);

            return $summary;
        });
    }
}
