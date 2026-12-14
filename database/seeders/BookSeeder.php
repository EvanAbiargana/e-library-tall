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
 * Buku contoh yang dibuat lewat factory. Cover diunduh sekali dari picsum.photos
 * dan PDF dibuat dengan dompdf, jadi tombol "Baca" langsung berfungsi.
 */
class BookSeeder extends Seeder
{
    private const COPIES_PER_BOOK = 2;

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

    public function run(): void
    {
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
                        $existing->addItems(self::COPIES_PER_BOOK);
                    }

                    continue;
                }

                $book = Book::factory()->for($category)->create([
                    'title' => $title,
                    'author' => $author,
                    'publisher' => 'Penerbit Contoh',
                    'description' => "Buku contoh: {$title}.",
                    'cover' => $this->downloadCover(Str::slug($title)),
                    'file_path' => $this->generatePdf($title, $author),
                ]);

                $book->addItems(self::COPIES_PER_BOOK);
            }
        }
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
