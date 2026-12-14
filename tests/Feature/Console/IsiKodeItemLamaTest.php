<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;

test('an expired loan without an item gets one', function () {
    $book = Book::factory()->create();
    $item = BookItem::factory()->for($book)->create();
    $loan = Loan::factory()->expired()->create(['book_id' => $book->id]);

    $this->artisan('data:isi-kode-item')->assertSuccessful();

    expect($loan->refresh()->book_item_id)->toBe($item->id);
});

test('loans that never held a copy stay empty', function () {
    $book = Book::factory()->create();
    BookItem::factory()->for($book)->create();
    $pending = Loan::factory()->create(['book_id' => $book->id]);
    $rejected = Loan::factory()->rejected()->create(['book_id' => $book->id]);
    $cancelled = Loan::factory()->cancelled()->create(['book_id' => $book->id]);

    $this->artisan('data:isi-kode-item')->assertSuccessful();

    expect($pending->refresh()->book_item_id)->toBeNull()
        ->and($rejected->refresh()->book_item_id)->toBeNull()
        ->and($cancelled->refresh()->book_item_id)->toBeNull();
});

test('dry run saves nothing', function () {
    $book = Book::factory()->create();
    BookItem::factory()->for($book)->create();
    $loan = Loan::factory()->expired()->create(['book_id' => $book->id]);

    $this->artisan('data:isi-kode-item', ['--dry-run' => true])
        ->expectsOutputToContain('tidak ada yang disimpan')
        ->assertSuccessful();

    expect($loan->refresh()->book_item_id)->toBeNull();
});

test('loans at the same time get different copies', function () {
    $book = Book::factory()->create();
    BookItem::factory()->count(2)->for($book)->create();
    $at = now()->subDays(20);
    $first = Loan::factory()->approved($at, 7, null, 'kadaluarsa')->create(['book_id' => $book->id]);
    $second = Loan::factory()->approved($at, 7, null, 'kadaluarsa')->create(['book_id' => $book->id]);

    $this->artisan('data:isi-kode-item')->assertSuccessful();

    expect($first->refresh()->book_item_id)->not->toBeNull()
        ->and($second->refresh()->book_item_id)->not->toBeNull()
        ->and($first->book_item_id)->not->toBe($second->book_item_id);
});

test('loans one after another can reuse the same copy', function () {
    $book = Book::factory()->create();
    $item = BookItem::factory()->for($book)->create();
    $first = Loan::factory()->approved(now()->subDays(30), 7, null, 'kadaluarsa')->create(['book_id' => $book->id]);
    $second = Loan::factory()->approved(now()->subDays(15), 7, null, 'kadaluarsa')->create(['book_id' => $book->id]);

    $this->artisan('data:isi-kode-item')->assertSuccessful();

    expect($first->refresh()->book_item_id)->toBe($item->id)
        ->and($second->refresh()->book_item_id)->toBe($item->id);
});

test('old history may overlap when there are fewer copies than loans', function () {
    $book = Book::factory()->create();
    $item = BookItem::factory()->for($book)->create();
    $at = now()->subDays(20);
    $first = Loan::factory()->approved($at, 7, null, 'kadaluarsa')->create(['book_id' => $book->id]);
    $second = Loan::factory()->approved($at, 7, null, 'kadaluarsa')->create(['book_id' => $book->id]);

    $this->artisan('data:isi-kode-item')->assertSuccessful();

    expect($first->refresh()->book_item_id)->toBe($item->id)
        ->and($second->refresh()->book_item_id)->toBe($item->id);
});

test('an active loan is skipped when every copy is already in use', function () {
    $book = Book::factory()->create();
    $item = BookItem::factory()->for($book)->create();
    Loan::factory()->active()->forItem($item)->create();
    $orphan = Loan::factory()->active()->create(['book_id' => $book->id]);

    $this->artisan('data:isi-kode-item')
        ->expectsOutputToContain('dilewati')
        ->assertSuccessful();

    expect($orphan->refresh()->book_item_id)->toBeNull();
});

test('books without copies are skipped and no copies are invented', function () {
    $loan = Loan::factory()->expired()->create();

    $this->artisan('data:isi-kode-item')->assertSuccessful();

    expect($loan->refresh()->book_item_id)->toBeNull();
    $this->assertDatabaseCount('book_items', 0);
});

test('running the command twice changes nothing the second time', function () {
    $book = Book::factory()->create();
    BookItem::factory()->for($book)->create();
    Loan::factory()->expired()->create(['book_id' => $book->id]);

    $this->artisan('data:isi-kode-item')
        ->expectsOutputToContain('1 peminjaman diisi')
        ->assertSuccessful();

    $this->artisan('data:isi-kode-item')
        ->expectsOutputToContain('0 peminjaman diisi')
        ->assertSuccessful();
});
