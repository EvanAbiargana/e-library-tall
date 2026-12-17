<?php

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\Loan;
use Database\Seeders\BookSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LoanSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

// Mocking: tidak ada unduhan atau file sungguhan saat test
function fakePicsum(int $status = 200): void
{
    Http::fake(['picsum.photos/*' => Http::response($status === 200 ? 'gambar-palsu' : '', $status)]);
}

function seedDemoData(): void
{
    test()->seed(DatabaseSeeder::class);
    test()->seed(BookSeeder::class);
    test()->seed(LoanSeeder::class);
}

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
});

test('book seeder creates the sample books with cover and pdf', function () {
    fakePicsum();
    $this->seed(BookSeeder::class);

    $this->assertDatabaseCount('books', collect(BookSeeder::BOOKS)->flatten(1)->count());

    Book::all()->each(fn (Book $book) => expect($book->items()->count())->toBe($book->hasPhysical() ? 2 : 0));

    Book::all()->each(function (Book $book) {
        expect(Storage::disk('public')->exists($book->cover))->toBeTrue();

        if ($book->hasDigital()) {
            expect(Storage::disk('local')->exists($book->file_path))->toBeTrue();
        } else {
            expect($book->file_path)->toBeNull();
        }
    });
});

test('book seeder creates books of every type', function () {
    fakePicsum();
    $this->seed(BookSeeder::class);

    expect(Book::pluck('type')->unique()->sort()->values()->all())->toBe(['digital', 'fisik', 'keduanya']);
});

test('running the book seeder twice does not duplicate books or download covers again', function () {
    fakePicsum();
    $total = collect(BookSeeder::BOOKS)->flatten(1)->count();

    $this->seed(BookSeeder::class);
    $this->seed(BookSeeder::class);

    $this->assertDatabaseCount('books', $total);
    $this->assertDatabaseCount('book_items', Book::where('type', '!=', 'digital')->count() * 2);
    $this->assertDatabaseCount('book_batches', 2);
    Http::assertSentCount($total);
});

test('book seeder puts every sample copy in a purchase batch', function () {
    fakePicsum();
    $this->seed(BookSeeder::class);

    $physical = Book::where('type', '!=', 'digital')->count();

    $this->assertDatabaseCount('book_batches', 2);
    expect(BookItem::whereNull('batch_id')->count())->toBe(0)
        ->and(BookItem::where('condition', 'baru')->count())->toBe($physical)
        ->and(BookItem::where('condition', 'baik')->count())->toBe($physical - count(BookSeeder::CONDITIONS))
        ->and(BookItem::where('condition', 'rusak_ringan')->count())
        ->toBe(collect(BookSeeder::CONDITIONS)->filter(fn ($c) => $c === 'rusak_ringan')->count())
        ->and(BookItem::where('condition', 'rusak_berat')->count())
        ->toBe(collect(BookSeeder::CONDITIONS)->filter(fn ($c) => $c === 'rusak_berat')->count())
        ->and(BookItem::where('condition', 'rusak_berat')->where('status', '!=', 'rusak')->count())->toBe(0);
});

test('book seeder gives every batch a supplier and unit price so the total cost is filled', function () {
    fakePicsum();
    $this->seed(BookSeeder::class);

    $batches = BookBatch::withCount('items')->get();

    expect($batches)->toHaveCount(2);

    foreach ($batches as $batch) {
        expect($batch->supplier)->not->toBeNull()
            ->and($batch->unit_price)->toBeGreaterThan(0)
            ->and($batch->totalPrice())->toBe($batch->unit_price * $batch->items_count);
    }
});

test('a failed cover download leaves the cover empty instead of crashing', function () {
    fakePicsum(500);

    $this->seed(BookSeeder::class);

    expect(Book::whereNull('cover')->count())->toBe(Book::count());
});

test('loan seeder creates loans in every status', function () {
    fakePicsum();
    seedDemoData();

    expect(Loan::count())->toBe(15);

    foreach (['pending', 'aktif', 'ditolak', 'kadaluarsa', 'dibatalkan'] as $status) {
        expect(Loan::where('status', $status)->count())->toBeGreaterThan(0);
    }
});

test('seeded loans follow the application rules', function () {
    fakePicsum();
    seedDemoData();

    $open = Loan::whereIn('status', ['pending', 'aktif'])->get();

    $open->groupBy('user_id')->each(fn ($loans) => expect($loans->count())->toBeLessThanOrEqual(3));
    $open->groupBy(fn (Loan $loan) => $loan->user_id.'-'.$loan->book_id)
        ->each(fn ($loans) => expect($loans->count())->toBe(1));

    // Buku fisik yang sudah diambil boleh lewat jatuh tempo selama belum dikembalikan
    Loan::where('status', 'aktif')->whereNull('handed_over_at')->get()->each(
        fn (Loan $loan) => expect($loan->expires_at->isFuture())->toBeTrue()
    );
    Loan::where('status', 'kadaluarsa')->get()->each(
        fn (Loan $loan) => expect($loan->expires_at->isPast())->toBeTrue()
    );
});

test('loan seeder records handovers and returns for physical loans', function () {
    fakePicsum();
    seedDemoData();

    expect(Loan::where('status', 'aktif')->whereNotNull('handed_over_at')->count())->toBeGreaterThan(0)
        ->and(Loan::where('status', 'aktif')->whereNull('handed_over_at')->count())->toBeGreaterThan(0)
        ->and(Loan::where('status', 'kadaluarsa')->count())->toBeGreaterThan(0)
        ->and(Loan::where('status', 'kadaluarsa')->whereNull('returned_at')->count())->toBe(0);
});

test('loan seeder only borrows the sample books', function () {
    fakePicsum();
    $realBook = Book::factory()->create(['title' => 'Buku Asli Milik Saya']);

    seedDemoData();

    $this->assertDatabaseMissing('loans', ['book_id' => $realBook->id]);
});

test('loan seeder does nothing when the sample books are missing', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(LoanSeeder::class);

    $this->assertDatabaseCount('loans', 0);
});

test('running the loan seeder twice does not duplicate loans', function () {
    fakePicsum();
    seedDemoData();
    $this->seed(LoanSeeder::class);

    expect(Loan::count())->toBe(15);
});

test('loan seeder records fines on returned loans, some paid and some unpaid', function () {
    fakePicsum();
    seedDemoData();

    $rate = (int) config('library.fine.late_per_day');
    $fined = Loan::withFine()->get();

    expect($fined)->toHaveCount(3)
        ->and($fined->whereNotNull('fine_paid_at'))->toHaveCount(1)
        ->and($fined->whereNull('fine_paid_at'))->toHaveCount(2)
        ->and($fined->sum(fn (Loan $loan) => $loan->fine_late))->toBe(5 * $rate)
        ->and($fined->max('fine_damage'))->toBe(Loan::damageFine('baik', 'rusak_berat'));

    $fined->whereNotNull('fine_paid_at')->each(
        fn (Loan $loan) => expect($loan->fine_paid_by)->not->toBeNull()
    );
    Loan::where('status', '!=', 'kadaluarsa')->get()->each(
        fn (Loan $loan) => expect($loan->totalFine())->toBe(0)
    );
});

test('loan seeder leaves one overdue and one almost due loan for the reminders', function () {
    fakePicsum();
    seedDemoData();

    $held = Loan::where('status', 'aktif')->whereNotNull('handed_over_at')->whereNull('returned_at')->get();

    expect($held->filter->isOverdue())->toHaveCount(1)
        ->and($held->filter(fn (Loan $loan) => ! $loan->isOverdue() && $loan->expires_at->lte(now()->addDay())))->toHaveCount(1);
});
