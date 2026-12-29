<?php

use App\Models\Book;
use App\Models\Loan;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\BookSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LibraryFeatureSeeder;
use Database\Seeders\LoanSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

test('seeder fitur hybrid mengisi data dan aman diulang', function () {
    Http::fake();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed([DatabaseSeeder::class, BookSeeder::class, LoanSeeder::class, LibraryFeatureSeeder::class]);
    $count = fn () => [User::count(), Loan::count(), Reservation::count(), Visit::count()];
    $first = $count();

    $this->seed(LibraryFeatureSeeder::class);

    expect($count())->toBe($first)
        ->and(Reservation::count())->toBe(1)
        ->and(Visit::count())->toBeGreaterThan(0)
        ->and(Book::whereNotNull('ddc')->count())->toBeGreaterThan(0)
        ->and(Loan::where('format', 'digital')->count())->toBeGreaterThan(0)
        ->and(User::where('email', 'guru@example.com')->value('member_no'))->not->toBeNull();
});
