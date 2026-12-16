<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Loan>
 */
class LoanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'book_id' => Book::factory(),
            'status' => 'pending',
            'requested_at' => now(),
        ];
    }

    /**
     * Peminjaman yang sudah disetujui dan masih berlaku.
     */
    public function active(int $days = 7): static
    {
        return $this->state(fn () => [
            'status' => 'aktif',
            'duration_days' => $days,
            'approved_by' => User::factory()->petugas(),
            'approved_at' => now(),
            'expires_at' => now()->addDays($days),
        ]);
    }

    /**
     * Status masih "aktif" tetapi batas waktunya sudah lewat.
     */
    public function overdue(): static
    {
        return $this->state(fn () => [
            'status' => 'aktif',
            'duration_days' => 7,
            'approved_by' => User::factory()->petugas(),
            'approved_at' => now()->subDays(10),
            'expires_at' => now()->subDay(),
        ]);
    }

    /**
     * Peminjaman yang disetujui pada waktu tertentu (status bisa "aktif" atau "kadaluarsa").
     */
    public function approved(CarbonInterface $at, int $days, ?User $by = null, string $status = 'aktif'): static
    {
        return $this->state(fn () => [
            'status' => $status,
            'duration_days' => $days,
            'approved_by' => $by->id ?? User::factory()->petugas(),
            'approved_at' => $at,
            'expires_at' => $at->copy()->addDays($days),
        ]);
    }

    /**
     * Peminjaman yang masa berlakunya sudah habis dan statusnya sudah "kadaluarsa".
     */
    public function expired(int $days = 7): static
    {
        return $this->approved(now()->subDays($days + 3), $days, null, 'kadaluarsa');
    }

    public function rejected(): static
    {
        return $this->state(['status' => 'ditolak']);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => 'dibatalkan']);
    }

    /**
     * Buku fisik sudah diserahkan petugas ke anggota.
     */
    public function handedOver(?CarbonInterface $at = null, ?User $by = null): static
    {
        return $this->state(fn () => [
            'handed_over_at' => $at ?? now(),
            'handed_over_by' => $by->id ?? User::factory()->petugas(),
        ]);
    }

    /**
     * Buku fisik sudah dikembalikan (status berakhir menjadi "kadaluarsa").
     */
    public function returned(?CarbonInterface $at = null, ?User $by = null): static
    {
        return $this->state(fn () => [
            'status' => 'kadaluarsa',
            'returned_at' => $at ?? now(),
            'returned_by' => $by->id ?? User::factory()->petugas(),
        ]);
    }

    public function forItem(?BookItem $item): static
    {
        return $this->state(fn () => $item
            ? ['book_id' => $item->book_id, 'book_item_id' => $item->id]
            : []);
    }
}
