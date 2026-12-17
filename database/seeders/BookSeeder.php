<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\Category;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Buku contoh yang dibuat lewat factory. Cover diunduh sekali dari picsum.photos
 * dan PDF dibuat dengan dompdf, jadi tombol "Baca" langsung berfungsi.
 *
 * Setiap buku fisik punya 2 eksemplar dari 2 batch pembelian: eksemplar pertama dari pembelian
 * awal (kondisi baik, atau rusak ringan/berat sesuai CONDITIONS), eksemplar kedua dari
 * pembelian tambahan (kondisi baru). Tiap batch punya supplier dan harga per eksemplar,
 * jadi total biaya batch muncul di halaman Batch.
 * Jenis buku diatur di TYPES; judul yang tidak ada di sana berjenis "keduanya" (fisik dan digital).
 */
class BookSeeder extends Seeder
{
    /**
     * @var array<string, list<array{0: string, 1: string}>>
     */
    public const BOOKS = [
        'Teknologi' => [
            ['Pemrograman Laravel untuk Pemula', 'Andi Pratama'],
            ['Dasar-Dasar Basis Data', 'Siti Rahma'],
            ['Pengantar Jaringan Komputer', 'Budi Santoso'],
        ],
        'Sains' => [
            ['Pengantar Fisika Modern', 'Dewi Lestari'],
            ['Kimia Dasar', 'Rudi Hartono'],
        ],
        'Sastra' => [
            ['Kumpulan Cerpen Senja', 'Maya Anggraini'],
            ['Antologi Puisi Hujan', 'Fajar Nugroho'],
        ],
    ];

    /**
     * Contoh buku digital murni (tanpa eksemplar) dan buku fisik murni (tanpa file).
     *
     * @var array<string, string>
     */
    public const TYPES = [
        'Kumpulan Cerpen Senja' => 'digital',
        'Antologi Puisi Hujan' => 'fisik',
    ];

    /**
     * Kondisi eksemplar dari pembelian awal. Judul yang tidak ada di sini berkondisi "baik".
     * Eksemplar rusak berat otomatis berstatus "rusak" (tidak bisa dipinjam). Eksemplar rusak
     * ringan masih bisa dipinjam. Judul yang dipakai LoanSeeder untuk 2 peminjaman aktif
     * (Pemrograman Laravel) sengaja tidak dirusak supaya kedua eksemplarnya tetap bisa dipinjam.
     *
     * @var array<string, string>
     */
    public const CONDITIONS = [
        'Dasar-Dasar Basis Data' => 'rusak_ringan',
        'Pengantar Jaringan Komputer' => 'rusak_ringan',
        'Pengantar Fisika Modern' => 'rusak_ringan',
        'Kimia Dasar' => 'rusak_berat',
        'Antologi Puisi Hujan' => 'rusak_berat',
    ];

    public function run(): void
    {
        $older = $this->batch('Pembelian awal koleksi', now()->subMonths(6), 'Toko Buku Gramedia', 85000);
        $newer = $this->batch('Tambahan koleksi', now()->subMonths(2), 'CV Pustaka Mandiri', 95000);

        foreach (self::BOOKS as $categoryName => $books) {
            $slug = Str::slug($categoryName);

            $category = Category::firstWhere('slug', $slug)
                ?? Category::factory()->create(['name' => $categoryName, 'slug' => $slug]);

            foreach ($books as [$title, $author]) {
                $existing = Book::firstWhere('title', $title);

                if ($existing) {
                    // Lengkapi cover yang dulu gagal diunduh.
                    if (! $existing->cover) {
                        $existing->update(['cover' => $this->downloadCover(Str::slug($title))]);
                    }

                    if ($existing->items()->doesntExist()) {
                        $this->addCopies($existing, $older, $newer);
                    }

                    continue;
                }

                $type = self::TYPES[$title] ?? 'keduanya';

                $book = Book::factory()->for($category)->create([
                    'type' => $type,
                    'title' => $title,
                    'author' => $author,
                    'publisher' => 'Penerbit Contoh',
                    'description' => "Buku contoh: {$title}.",
                    'cover' => $this->downloadCover(Str::slug($title)),
                    'file_path' => $type === 'fisik' ? null : $this->generatePdf($title, $author),
                    'file_type' => $type === 'fisik' ? null : 'pdf',
                ]);

                $this->addCopies($book, $older, $newer);
            }
        }
    }

    /**
     * Batch contoh dicari lewat keterangannya, jadi seeder aman dijalankan berulang kali.
     */
    private function batch(string $notes, CarbonInterface $purchasedAt, string $supplier, int $unitPrice): BookBatch
    {
        $batch = BookBatch::firstWhere('notes', $notes) ?? BookBatch::create([
            'code' => BookBatch::nextCode(),
            'purchased_at' => $purchasedAt->toDateString(),
            'notes' => $notes,
        ]);

        // Lengkapi batch lama yang dibuat sebelum kolom supplier dan harga ada
        if ($batch->supplier === null || $batch->unit_price === null) {
            $batch->update(['supplier' => $supplier, 'unit_price' => $unitPrice]);
        }

        return $batch;
    }

    private function addCopies(Book $book, BookBatch $older, BookBatch $newer): void
    {
        if (! $book->hasPhysical()) {
            return;
        }

        $condition = self::CONDITIONS[$book->title] ?? 'baik';

        $book->addItems(1, $older)->each(fn (BookItem $item) => $item->applyChanges([
            'condition' => $condition,
            'status' => $condition === 'rusak_berat' ? 'rusak' : 'tersedia',
        ]));
        $book->addItems(1, $newer);
    }

    /**
     * Unduh cover 300x400 (rasio 3:4). "seed" membuat gambar selalu sama untuk judul yang sama.
     */
    private function downloadCover(string $seed): ?string
    {
        $path = "covers/{$seed}.jpg";

        if (Storage::disk('public')->exists($path)) {
            return $path;
        }

        $response = Http::timeout(20)->get("https://picsum.photos/seed/{$seed}/300/400");

        if (! $response->successful()) {
            $this->command?->warn("Gagal mengunduh cover untuk '{$seed}', dikosongkan.");

            return null;
        }

        Storage::disk('public')->put($path, $response->body());

        return $path;
    }

    /**
     * Buat PDF contoh (4 halaman) per buku memakai dompdf.
     */
    private function generatePdf(string $title, string $author): string
    {
        $path = 'books/'.Str::slug($title).'.pdf';

        if (Storage::disk('local')->exists($path)) {
            return $path;
        }

        $lorem = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor '
            .'incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud '
            .'exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat.';

        $html = '<h1 style="text-align:center;margin-top:200px">'.e($title).'</h1>'
            .'<p style="text-align:center">'.e($author).'</p>';

        foreach (range(1, 3) as $page) {
            $html .= '<div style="page-break-before:always"><h2>Bab '.$page.'</h2>'
                .str_repeat('<p>'.$lorem.'</p>', 8).'</div>';
        }

        Storage::disk('local')->put($path, Pdf::loadHTML($html)->output());

        return $path;
    }
}
