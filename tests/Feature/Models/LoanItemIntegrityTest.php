<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use Illuminate\Database\QueryException;

function integrityItem(): BookItem
{
    return BookItem::factory()->for(Book::factory()->create())->create();
}

test('the database refuses a second running loan on the same copy', function () {
    $item = integrityItem();
    Loan::factory()->active()->forItem($item)->create();

    expect(fn () => Loan::factory()->active()->handedOver()->forItem($item)->create())
        ->toThrow(QueryException::class);
});

test('a copy can be loaned again once the earlier loan was returned or ended', function () {
    $item = integrityItem();
    Loan::factory()->active()->handedOver()->returned()->forItem($item)->create();
    Loan::factory()->expired()->forItem($item)->create();

    $loan = Loan::factory()->active()->forItem($item)->create();

    expect($loan->exists)->toBeTrue();
});

test('a reservation that was never picked up does not block the next approval', function () {
    $item = integrityItem();
    $stale = Loan::factory()->overdue()->forItem($item)->create();

    expect($stale->handed_over_at)->toBeNull();

    $claimed = $item->book->claimFreeItem();

    expect($claimed?->is($item))->toBeTrue()
        ->and($stale->refresh()->status)->toBe('kadaluarsa');

    Loan::factory()->active()->forItem($claimed)->create();
});

test('a loan cannot point at a copy that belongs to another book', function () {
    $other = integrityItem();
    $book = Book::factory()->create();

    expect(fn () => Loan::factory()->active()->create(['book_id' => $book->id, 'book_item_id' => $other->id]))
        ->toThrow(InvalidArgumentException::class);
});

test('moving a loan to another copy of the same book is allowed', function () {
    $book = Book::factory()->create();
    $first = BookItem::factory()->for($book)->create();
    $second = BookItem::factory()->for($book)->create();
    $loan = Loan::factory()->active()->forItem($first)->create();

    $loan->update(['book_item_id' => $second->id]);

    expect($loan->refresh()->book_item_id)->toBe($second->id);
});
