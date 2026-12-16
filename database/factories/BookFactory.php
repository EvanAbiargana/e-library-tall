<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Book>
 */
class BookFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'title' => fake()->unique()->bothify('Buku ????-###'),
            'author' => fake()->name(),
            'isbn' => fake()->unique()->isbn13(),
            'type' => 'keduanya',
            'publisher' => fake()->company(),
            'year' => fake()->numberBetween(1990, (int) date('Y')),
            'description' => fake()->paragraph(),
            'cover' => 'covers/sample.jpg',
            'file_path' => 'books/sample.pdf',
            'file_type' => 'pdf',
        ];
    }

    public function digitalOnly(): static
    {
        return $this->state(['type' => 'digital']);
    }

    public function physicalOnly(): static
    {
        return $this->state(['type' => 'fisik', 'file_path' => null, 'file_type' => null]);
    }
}
