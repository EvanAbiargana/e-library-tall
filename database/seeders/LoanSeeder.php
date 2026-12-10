<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Data peminjaman contoh untuk demo dan laporan. Hanya meminjam buku contoh
 * dari BookSeeder. Jalankan setelah DatabaseSeeder dan BookSeeder.
 */
class LoanSeeder extends Seeder
{
    /**
     * Skenario: [indeks anggota, indeks buku, status, hari sejak diajukan, durasi hari].
     * Tiap anggota maksimal 3 peminjaman pending/aktif, sesuai aturan aplikasi.
     *
     * @var list<array{0: int, 1: int, 2: string, 3: int, 4: int|null}>
     */
    private const SCENARIOS = [
        // Anggota 0 = user@example.com
        [0, 0, 'aktif', 1, 7],
        [0, 1, 'pending', 0, null],
        [0, 2, 'kadaluarsa', 20, 7],
        [0, 3, 'ditolak', 12, null],
        // Anggota 1
        [1, 0, 'aktif', 2, 14],
        [1, 4, 'pending', 0, null],
        [1, 1, 'dibatalkan', 9, null],
        // Anggota 2
        [2, 2, 'aktif', 1, 3],
        [2, 5, 'ditolak', 6, null],
        [2, 3, 'kadaluarsa', 30, 14],
        // Anggota 3
        [3, 6, 'pending', 0, null],
        [3, 0, 'kadaluarsa', 15, 3],
    ];

    public function run(): void
    {
        $petugas = User::where('role', 'petugas')->first();

        // Hanya memakai buku contoh dari BookSeeder (dicocokkan lewat judul),
        // jadi buku asli di database tidak ikut dipakai.
        $titles = collect(BookSeeder::BOOKS)
            ->flatten(1)
            ->map(fn (array $book) => $book[0])
            ->values();
        $found = Book::whereIn('title', $titles)->get()->keyBy('title');
        $books = $titles->map(fn (string $title) => $found->get($title))->filter()->values();

        if (! $petugas || $books->count() < $titles->count()) {
            $this->command?->warn('Jalankan DatabaseSeeder dan BookSeeder dulu (butuh akun petugas dan semua buku contoh).');

            return;
        }

        $members = collect([User::where('email', 'user@example.com')->first()])
            ->filter()
            ->concat(collect(range(1, 3))->map(fn (int $i) => User::updateOrCreate(
                ['email' => "anggota{$i}@example.com"],
                [
                    'name' => "Anggota {$i}",
                    'role' => 'user',
                    'phone' => '0812345678'.$i,
                    'address' => 'Jl. Contoh No. '.$i,
                    'password' => Hash::make('12345678'),
                ],
            )))
            ->values();

        foreach (self::SCENARIOS as [$memberIndex, $bookIndex, $status, $daysAgo, $duration]) {
            $member = $members[$memberIndex] ?? null;

            if (! $member) {
                continue;
            }

            $requestedAt = now()->subDays($daysAgo);
            $attributes = ['status' => $status, 'requested_at' => $requestedAt];

            // Peminjaman yang pernah disetujui (aktif atau sudah kadaluarsa).
            if (in_array($status, ['aktif', 'kadaluarsa'], true) && $duration) {
                $approvedAt = $requestedAt->copy()->addHours(2);

                $attributes += [
                    'duration_days' => $duration,
                    'approved_by' => $petugas->id,
                    'approved_at' => $approvedAt,
                    'expires_at' => $approvedAt->copy()->addDays($duration),
                ];
            }

            Loan::updateOrCreate(
                ['user_id' => $member->id, 'book_id' => $books[$bookIndex]->id, 'status' => $status],
                $attributes,
            );
        }
    }
}
