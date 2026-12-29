<?php

namespace App\Support;

use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class SpreadsheetImport
{
    public const COLUMNS = [
        'buku' => ['judul', 'penulis', 'kategori', 'isbn', 'ddc', 'nomor_panggil', 'penerbit', 'tahun', 'eksemplar'],
        'siswa' => ['nis', 'nama', 'email', 'kelas', 'telepon', 'alamat', 'password'],
    ];

    private const MAX_ROWS = 500;

    /**
     * Semua baris diperiksa dulu; satu saja salah, tidak ada yang disimpan.
     *
     * @return array{int, int} jumlah ditambahkan dan dilewati karena sudah ada
     */
    public static function run(string $type, string $path): array
    {
        $rows = self::read($type, $path);
        $rules = $type === 'buku'
            ? [
                'judul' => ['required', 'max:255'], 'penulis' => ['required', 'max:255'], 'kategori' => ['required', 'max:255'],
                'isbn' => ['nullable', 'max:20'], 'ddc' => ['nullable', 'max:20'], 'nomor_panggil' => ['nullable', 'max:50'],
                'penerbit' => ['nullable', 'max:255'], 'tahun' => ['nullable', 'integer', 'between:1901,2155'],
                'eksemplar' => ['required', 'integer', 'between:1,100'],
            ]
            : [
                'nis' => ['required', 'max:30'], 'nama' => ['required', 'max:255'], 'email' => ['required', 'email', 'max:255'],
                'kelas' => ['nullable', 'max:30'], 'telepon' => ['nullable', 'max:20'], 'alamat' => ['nullable', 'max:500'],
                'password' => ['required', 'min:8'],
            ];

        $errors = [];
        foreach ($rows as $line => $row) {
            foreach (Validator::make($row, $rules)->errors()->all() as $message) {
                $errors[] = "Baris {$line}: {$message}";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 10)]);
        }

        return DB::transaction(function () use ($type, $rows) {
            $added = 0;
            foreach ($rows as $row) {
                $added += (int) ($type === 'buku' ? self::book($row) : self::student($row));
            }

            return [$added, count($rows) - $added];
        });
    }

    /**
     * @return array<int, array<string, string|null>> kunci = nomor baris di berkas
     */
    private static function read(string $type, string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($path)->getActiveSheet()->toArray(null, true, false, false);

        $header = array_map(fn ($cell) => strtolower(trim((string) $cell)), array_shift($sheet) ?? []);
        $missing = array_diff(self::COLUMNS[$type], $header);

        if ($missing !== []) {
            throw ValidationException::withMessages(['file' => 'Kolom tidak ada: '.implode(', ', $missing)]);
        }

        $rows = [];
        foreach ($sheet as $index => $cells) {
            $row = [];
            foreach ($header as $i => $column) {
                $value = $cells[$i] ?? null;
                // Angka panjang (ISBN, NIS) jangan sampai jadi notasi ilmiah
                $value = is_float($value) ? number_format($value, 0, '', '') : trim((string) $value);
                $row[$column] = $value === '' ? null : $value;
            }

            if (array_filter($row) !== []) {
                $rows[$index + 2] = $row;
            }
        }

        if ($rows === [] || count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'Isi berkas harus 1 sampai '.self::MAX_ROWS.' baris.']);
        }

        return $rows;
    }

    /**
     * @param  array<string, string|null>  $row
     */
    private static function book(array $row): bool
    {
        $isbn = $row['isbn'] === null ? null : strtoupper((string) preg_replace('/[^0-9Xx]/', '', $row['isbn']));
        $exists = $isbn
            ? Book::withTrashed()->where('isbn', $isbn)->exists()
            : Book::withTrashed()->where('title', $row['judul'])->where('author', $row['penulis'])->exists();

        if ($exists) {
            return false;
        }

        $book = Book::create([
            'title' => $row['judul'], 'author' => $row['penulis'], 'isbn' => $isbn ?: null, 'type' => 'fisik',
            'category_id' => Category::firstOrCreate(
                ['slug' => Str::slug((string) $row['kategori'])],
                ['name' => $row['kategori']],
            )->id,
            'publisher' => $row['penerbit'], 'year' => $row['tahun'], 'ddc' => $row['ddc'], 'call_number' => $row['nomor_panggil'],
        ]);
        $book->addItems((int) $row['eksemplar']);

        return true;
    }

    /**
     * @param  array<string, string|null>  $row
     */
    private static function student(array $row): bool
    {
        if (User::withTrashed()->where('email', $row['email'])->orWhere('member_no', $row['nis'])->exists()) {
            return false;
        }

        User::create([
            'name' => $row['nama'], 'email' => $row['email'], 'password' => $row['password'], 'role' => 'user',
            'member_no' => $row['nis'], 'class_name' => $row['kelas'], 'member_type' => 'siswa',
            'phone' => $row['telepon'] ?? '-', 'address' => $row['alamat'] ?? '-', 'is_active' => true,
        ]);

        return true;
    }
}
