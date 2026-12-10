<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Category;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mengisi data buku contoh. Cover diunduh sekali dari picsum.photos lalu
 * disimpan di storage/app/public/covers, sehingga view yang sudah ada
 * (asset('storage/'.$book->cover)) tidak perlu diubah.
 */
class BookSeeder extends Seeder
{
    /**
     * @var array<string, list<array{0: string, 1: string}>>
     */
    private const BOOKS = [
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

    public function run(): void
    {
        foreach (self::BOOKS as $categoryName => $books) {
            $category = Category::firstOrCreate(
                ['slug' => Str::slug($categoryName)],
                ['name' => $categoryName],
            );

            foreach ($books as [$title, $author]) {
                Book::updateOrCreate(
                    ['title' => $title],
                    [
                        'category_id' => $category->id,
                        'author' => $author,
                        'publisher' => 'Penerbit Contoh',
                        'year' => random_int(2015, 2025),
                        'description' => "Buku contoh: {$title}.",
                        'cover' => $this->downloadCover(Str::slug($title)),
                        'file_path' => $this->generatePdf($title, $author),
                        'file_type' => 'pdf',
                    ],
                );
            }
        }
    }

    /**
     * Unduh cover 300x400 (rasio 3:4, sama dengan tampilan di beranda).
     * "seed" membuat gambar selalu sama untuk judul yang sama.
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
     * Buat PDF contoh (4 halaman) per buku memakai dompdf yang sudah terpasang,
     * jadi tidak perlu internet dan tombol "Baca" langsung berfungsi.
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
