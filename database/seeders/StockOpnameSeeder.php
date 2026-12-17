<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\BookItem;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

/**
 * Stock opname contoh: dua sesi yang sudah selesai (hasilnya dibekukan) dan satu sesi yang
 * masih berjalan dengan sebagian eksemplar sudah dipindai. Jalankan setelah BookSeeder dan
 * LoanSeeder, karena hasil "sedang dipinjam" bergantung pada peminjaman yang berjalan.
 *
 * Hasil tiap sesi mengikuti alur aplikasi: daftar awal dari snapshot(), pemindaian mengisi
 * scanned_at, lalu finish() membekukan hasilnya. Aman dijalankan berulang kali (dicocokkan
 * lewat judul sesi).
 */
class StockOpnameSeeder extends Seeder
{
    /**
     * Rak per kategori buku contoh. Hanya mengisi eksemplar yang belum punya lokasi.
     *
     * @var array<string, string>
     */
    private const RACKS = [
        'Teknologi' => 'Rak A1',
        'Sains' => 'Rak B1',
        'Sastra' => 'Rak C1',
    ];

    public function run(): void
    {
        $petugas = User::where('role', 'petugas')->first();

        if (! $petugas || BookItem::query()->doesntExist()) {
            $this->command?->warn('Jalankan DatabaseSeeder, BookSeeder, dan LoanSeeder dulu (butuh akun petugas dan eksemplar buku).');

            return;
        }

        $this->assignLocations();

        // Sesi yang selesai dibuat lebih dulu, sesi berjalan terakhir (hanya boleh ada satu yang berjalan).
        // Argumen: judul, lokasi, hari sejak dimulai, jumlah eksemplar yang sengaja tidak dipindai, ada yang di luar daftar.
        $this->finished('Opname Rak A1', 'Rak A1', 60, 1, true, 'Pencocokan rutin rak Teknologi.', $petugas);
        $this->finished('Opname Seluruh Perpustakaan', null, 14, 2, false, 'Opname akhir bulan, satu kali jalan untuk seluruh koleksi.', $petugas);
        $this->running('Opname Rak B1', 'Rak B1', $petugas);
    }

    /**
     * Beri lokasi rak pada eksemplar buku contoh yang belum punya lokasi.
     */
    private function assignLocations(): void
    {
        foreach (BookSeeder::BOOKS as $category => $books) {
            foreach ($books as [$title]) {
                $book = Book::firstWhere('title', $title);

                if (! $book) {
                    continue;
                }

                foreach ($book->items()->whereNull('location')->get() as $item) {
                    $item->applyChanges(['location' => self::RACKS[$category]]);
                }
            }
        }
    }

    /**
     * Sesi selesai: hampir semua eksemplar dipindai kecuali yang sedang dipinjam dan beberapa yang sengaja dilewati.
     */
    private function finished(string $title, ?string $location, int $daysAgo, int $skip, bool $withUnexpected, string $notes, User $by): void
    {
        if (StockOpname::where('title', $title)->exists()) {
            return;
        }

        $startedAt = now()->subDays($daysAgo)->setTime(9, 0);
        $opname = $this->start($title, $location, $startedAt, $notes, $by);

        if ($opname === null) {
            return;
        }

        $this->scanExpected($opname, $startedAt, $skip, null, $by);

        if ($withUnexpected) {
            $this->scanUnexpected($opname, $startedAt->copy()->addMinutes(40), $by);
        }

        $opname->finish($by, false);

        // Waktu selesai dimundurkan supaya riwayat terlihat wajar
        $finishedAt = $startedAt->copy()->addHours(2);

        $opname->forceFill(['finished_at' => $finishedAt, 'updated_at' => $finishedAt])->save();
    }

    /**
     * Sesi berjalan: sekitar separuh eksemplar sudah dipindai, hasilnya belum dibekukan.
     */
    private function running(string $title, ?string $location, User $by): void
    {
        if (StockOpname::where('title', $title)->exists() || StockOpname::running()->exists()) {
            return;
        }

        $startedAt = now()->subHour();
        $opname = $this->start($title, $location, $startedAt, 'Sedang berjalan, silakan lanjutkan pemindaian.', $by);

        if ($opname === null) {
            return;
        }

        $expected = $opname->items()->where('expected', true)->count();

        $this->scanExpected($opname, $startedAt, 0, intdiv($expected, 2), $by);
    }

    private function start(string $title, ?string $location, CarbonInterface $startedAt, string $notes, User $by): ?StockOpname
    {
        $opname = StockOpname::create([
            'title' => $title,
            'location' => $location,
            'status' => 'berjalan',
            'notes' => $notes,
            'started_by' => $by->id,
            'started_at' => $startedAt,
        ]);

        // Tidak ada eksemplar untuk cakupan ini: sesi kosong tidak berguna
        if ($opname->snapshot() === 0) {
            $opname->delete();

            return null;
        }

        $opname->forceFill(['created_at' => $startedAt, 'updated_at' => $startedAt])->save();

        return $opname;
    }

    /**
     * Pindai eksemplar dari daftar awal. Eksemplar yang sedang dipinjam tidak dipindai (wajar tidak ada di rak),
     * lalu $skip eksemplar pertama dilewati sebagai "belum ditemukan". $limit membatasi jumlah yang dipindai.
     */
    private function scanExpected(StockOpname $opname, CarbonInterface $startedAt, int $skip, ?int $limit, User $by): void
    {
        $rows = $opname->items()->where('expected', true)->with('bookItem')->orderBy('id')->get()
            ->reject(fn (StockOpnameItem $row) => $row->bookItem->loans()->running()->exists())
            ->values()
            ->slice($skip);

        if ($limit !== null) {
            $rows = $rows->take($limit);
        }

        foreach ($rows->values() as $index => $row) {
            $row->update(['scanned_at' => $startedAt->copy()->addSeconds(30 * ($index + 1)), 'scanned_by' => $by->id]);
        }
    }

    /**
     * Pindai satu eksemplar dari lokasi lain, sehingga tercatat "di luar daftar".
     */
    private function scanUnexpected(StockOpname $opname, CarbonInterface $at, User $by): void
    {
        if ($opname->location === null) {
            return;
        }

        $item = BookItem::query()
            ->whereNotNull('location')->where('location', '!=', $opname->location)
            ->whereNotIn('id', $opname->items()->pluck('book_item_id'))
            ->orderBy('id')
            ->first();

        if (! $item) {
            return;
        }

        StockOpnameItem::create([
            'stock_opname_id' => $opname->id,
            'book_item_id' => $item->id,
            'expected' => false,
            'scanned_at' => $at,
            'scanned_by' => $by->id,
        ]);
    }
}
