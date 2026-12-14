<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;

function bookWithStock(Book $book): Book
{
    return Book::withStock()->findOrFail($book->id);
}

test('available count equals usable items when nobody is borrowing', function () {
    $book = Book::factory()->create();
    BookItem::factory()->count(3)->for($book)->create();

    expect(bookWithStock($book)->availableCount())->toBe(3);
});

test('damaged and lost items are not counted', function () {
    $book = Book::factory()->create();
    BookItem::factory()->for($book)->create();
    BookItem::factory()->for($book)->damaged()->create();
    BookItem::factory()->for($book)->lost()->create();

    $stock = bookWithStock($book);

    expect($stock->usable_items_count)->toBe(1)
        ->and($stock->availableCount())->toBe(1);
});

test('an active loan takes the copy it is attached to', function () {
    $book = Book::factory()->create();
    $items = BookItem::factory()->count(3)->for($book)->create();
    Loan::factory()->active()->forItem($items->first())->create();

    expect(bookWithStock($book)->availableCount())->toBe(2);
});

test('pending, rejected and cancelled loans do not take a copy', function () {
    $book = Book::factory()->create();
    BookItem::factory()->count(2)->for($book)->create();
    Loan::factory()->create(['book_id' => $book->id]);
    Loan::factory()->rejected()->create(['book_id' => $book->id]);
    Loan::factory()->cancelled()->create(['book_id' => $book->id]);

    expect(bookWithStock($book)->availableCount())->toBe(2);
});

test('an overdue loan frees its copy even before expireOverdue() runs', function () {
    $book = Book::factory()->create();
    $item = BookItem::factory()->for($book)->create();
    Loan::factory()->overdue()->forItem($item)->create();

    expect(bookWithStock($book)->availableCount())->toBe(1);
});

test('an expired loan frees its copy', function () {
    $book = Book::factory()->create();
    $item = BookItem::factory()->for($book)->create();
    Loan::factory()->expired()->forItem($item)->create();

    expect(bookWithStock($book)->availableCount())->toBe(1);
});

test('a damaged copy that is still on loan is not subtracted twice', function () {
    $book = Book::factory()->create();
    $damaged = BookItem::factory()->for($book)->damaged()->create();
    BookItem::factory()->for($book)->create();
    Loan::factory()->active()->forItem($damaged)->create();

    expect(bookWithStock($book)->availableCount())->toBe(1);
});
