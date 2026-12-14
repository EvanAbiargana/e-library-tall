<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\BookItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookItem>
 */
class BookItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'book_id' => Book::factory(),
            'code' => strtoupper(fake()->unique()->bothify('ITM-????-####')),
            'status' => 'tersedia',
            'condition' => 'baru',
            'notes' => null,
        ];
    }

    public function damaged(): static
    {
        return $this->state(['status' => 'rusak']);
    }

    public function lost(): static
    {
        return $this->state(['status' => 'hilang']);
    }
}
