<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use Illuminate\Database\QueryException;

test('a book can have several items', function () {
    $book = Book::factory()->create();
    BookItem::factory()->count(3)->for($book)->create();

    expect($book->items)->toHaveCount(3)
        ->and($book->items->first()->book->is($book))->toBeTrue();
});

test('item code must be unique', function () {
    BookItem::factory()->create(['code' => 'BK-00001-01']);

    expect(fn () => BookItem::factory()->create(['code' => 'BK-00001-01']))
        ->toThrow(QueryException::class);
});

test('new items are usable by default', function () {
    $item = BookItem::factory()->create();

    expect($item->status)->toBe('tersedia');
});

test('items added to a book start in new condition', function () {
    $book = Book::factory()->create();

    expect($book->addItems(1)->first()->fresh()->condition)->toBe('baru');
});

test('every condition has a label', function () {
    foreach (BookItem::CONDITIONS as $condition) {
        expect(BookItem::conditionLabel($condition))->not->toBe('');
    }
});

test('usable scope skips damaged and lost items', function () {
    $book = Book::factory()->create();
    BookItem::factory()->for($book)->create();
    BookItem::factory()->for($book)->damaged()->create();
    BookItem::factory()->for($book)->lost()->create();

    expect($book->items()->usable()->count())->toBe(1);
});

test('deleting a book also marks its items as deleted', function () {
    $item = BookItem::factory()->create();

    $item->book->delete();

    $this->assertSoftDeleted('book_items', ['id' => $item->id]);
});

test('a loan can point to an item', function () {
    $item = BookItem::factory()->create();
    $loan = Loan::factory()->create(['book_id' => $item->book_id, 'book_item_id' => $item->id]);

    expect($loan->bookItem->is($item))->toBeTrue()
        ->and($item->loans->first()->is($loan))->toBeTrue();
});

test('a loan without an item still works', function () {
    $loan = Loan::factory()->create();

    expect($loan->book_item_id)->toBeNull()
        ->and($loan->bookItem)->toBeNull();
});

test('addItems() creates items with sequential codes', function () {
    $book = Book::factory()->create();

    $items = $book->addItems(3);

    expect($items)->toHaveCount(3)
        ->and($items->pluck('code')->all())->toBe([
            sprintf('BK-%05d-01', $book->id),
            sprintf('BK-%05d-02', $book->id),
            sprintf('BK-%05d-03', $book->id),
        ]);
});

test('addItems() continues after the highest existing number', function () {
    $book = Book::factory()->create();
    $book->addItems(2);

    $more = $book->addItems(2);

    expect($more->pluck('code')->all())->toBe([
        sprintf('BK-%05d-03', $book->id),
        sprintf('BK-%05d-04', $book->id),
    ]);
});

test('addItems() skips numbers that are still in use after a deletion in the middle', function () {
    $book = Book::factory()->create();
    $book->addItems(3);
    $book->items()->where('code', sprintf('BK-%05d-02', $book->id))->delete();

    $next = $book->addItems(1)->first();

    expect($next->code)->toBe(sprintf('BK-%05d-04', $book->id));
});

test('codes of different books never collide', function () {
    $first = Book::factory()->create();
    $second = Book::factory()->create();

    $first->addItems(2);
    $second->addItems(2);

    expect(BookItem::count())->toBe(4)
        ->and(BookItem::distinct()->count('code'))->toBe(4);
});
