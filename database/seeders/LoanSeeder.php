<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Peminjaman contoh yang dibuat lewat LoanFactory. Hanya memakai buku contoh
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
        // Contoh denda dan pengingat
        [1, 4, 'kadaluarsa', 40, 7],  // dikembalikan terlambat dan rusak berat, denda belum lunas
        [2, 6, 'aktif', 12, 7],       // sudah diambil, lewat jatuh tempo ~5 hari, belum dikembalikan (pengingat terlambat)
        [3, 2, 'aktif', 7, 7],        // sudah diambil, jatuh tempo beberapa jam lagi (pengingat jatuh tempo)
    ];

    /**
     * Pengembalian peminjaman "kadaluarsa", dikunci dengan nomor skenario di SCENARIOS (mulai dari 0).
     * late_days: hari terlambat saat dikembalikan. condition: kondisi eksemplar saat dikembalikan
     * (dianggap baik sebelum dipinjam). paid: apakah denda sudah dilunasi.
     * Skenario tanpa entri di sini: tepat waktu bila sudah lewat 20 hari, selain itu terlambat 2 hari, tanpa denda rusak.
     *
     * @var array<int, array{late_days: int, condition: string, paid: bool}>
     */
    private const RETURNS = [
        9 => ['late_days' => 0, 'condition' => 'rusak_ringan', 'paid' => true],
        11 => ['late_days' => 2, 'condition' => 'baik', 'paid' => false],
        12 => ['late_days' => 3, 'condition' => 'rusak_berat', 'paid' => false],
    ];

    public function run(): void
    {
        $petugas = User::where('role', 'petugas')->first();
        $demoUser = User::where('email', 'user@example.com')->first();

        // Hanya memakai buku contoh dari BookSeeder (dicocokkan lewat judul).
        $titles = collect(BookSeeder::BOOKS)
            ->flatten(1)
            ->map(fn (array $book) => $book[0])
            ->values();
        $found = Book::whereIn('title', $titles)->get()->keyBy('title');
        $books = $titles->map(fn (string $title) => $found->get($title))->filter()->values();

        if (! $petugas || ! $demoUser || $books->count() < $titles->count()) {
            $this->command?->warn('Jalankan DatabaseSeeder dan BookSeeder dulu (butuh akun petugas, user demo, dan semua buku contoh).');

            return;
        }

        $members = collect([$demoUser])
            ->concat(collect(range(1, 3))->map(fn (int $i) => $this->member($i)))
            ->values();

        foreach (self::SCENARIOS as $index => $scenario) {
            $member = $members[$scenario[0]];
            $book = $books[$scenario[1]];
            $status = $scenario[2];
            $daysAgo = $scenario[3];
            $duration = $scenario[4] ?? 7;

            if (Loan::where(['user_id' => $member->id, 'book_id' => $book->id, 'status' => $status])->exists()) {
                continue;
            }

            $requestedAt = now()->subDays($daysAgo);
            $approvedAt = $requestedAt->copy()->addHours(2);

            $factory = Loan::factory()
                ->for($member)
                ->for($book)
                ->state([
                    'requested_at' => $requestedAt,
                    'format' => $book->type === 'digital' ? 'digital' : 'fisik',
                ]);

            // Buku fisik yang sudah lewat sehari sejak disetujui dianggap sudah diambil anggota
            $handedOver = $status === 'aktif' && $daysAgo >= 2;

            $factory = match ($status) {
                'aktif' => $factory->approved($approvedAt, $duration, $petugas)->forItem($book->claimFreeItem()),
                'kadaluarsa' => $factory->approved($approvedAt, $duration, $petugas, 'kadaluarsa')
                    ->forItem($book->items()->orderBy('id')->first()),
                'ditolak' => $factory->rejected(),
                'dibatalkan' => $factory->cancelled(),
                default => $factory,
            };

            if ($handedOver) {
                $factory = $factory->handedOver($approvedAt->copy()->addHour(), $petugas);
            }

            // Yang sudah berakhir dianggap dikembalikan: tepat waktu untuk yang lama, terlambat 2 hari untuk yang baru
            // (atau sesuai RETURNS). Denda dicatat seperti saat petugas memproses pengembalian.
            if ($status === 'kadaluarsa') {
                $return = self::RETURNS[$index] ?? [
                    'late_days' => $daysAgo >= 20 ? 0 : 2,
                    'condition' => 'baik',
                    'paid' => false,
                ];
                $dueAt = $approvedAt->copy()->addDays($duration);
                $returnedAt = $dueAt->copy()->addDays($return['late_days'])->min(now());
                $fineLate = $return['late_days'] * (int) config('library.fine.late_per_day');
                $fineDamage = Loan::damageFine('baik', $return['condition']);
                $paid = ($fineLate + $fineDamage) > 0 && $return['paid'];

                $factory = $factory->returned($returnedAt, $petugas)->state([
                    'fine_late' => $fineLate,
                    'fine_damage' => $fineDamage,
                    'fine_paid_at' => $paid ? $returnedAt->copy()->addHours(3) : null,
                    'fine_paid_by' => $paid ? $petugas->id : null,
                ]);
            }

            $factory->create();
        }
    }

    private function member(int $number): User
    {
        $email = "anggota{$number}@example.com";

        return User::firstWhere('email', $email) ?? User::factory()->create([
            'name' => "Anggota {$number}",
            'email' => $email,
            'role' => 'user',
            'phone' => '0812345678'.$number,
            'address' => 'Jl. Contoh No. '.$number,
            'password' => Hash::make('12345678'),
        ]);
    }
}
