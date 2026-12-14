<?php

namespace Database\Factories;

use App\Models\BookBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookBatch>
 */
class BookBatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('BATCH-T????')),
            'purchased_at' => fake()->dateTimeBetween('-2 years', 'now')->format('Y-m-d'),
            'notes' => null,
        ];
    }
}
