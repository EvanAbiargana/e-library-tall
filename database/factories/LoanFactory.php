<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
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
}
