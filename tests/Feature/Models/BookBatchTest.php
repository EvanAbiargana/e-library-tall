<?php

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;

test('a batch can hold items of several books', function () {
    $batch = BookBatch::factory()->create();
    BookItem::factory()->create(['batch_id' => $batch->id]);
    BookItem::factory()->create(['batch_id' => $batch->id]);

    expect($batch->items)->toHaveCount(2)
        ->and($batch->items->first()->batch->is($batch))->toBeTrue()
        ->and($batch->items->pluck('book_id')->unique())->toHaveCount(2);
});

test('deleting a batch keeps its items but clears their batch', function () {
    $item = BookItem::factory()->create(['batch_id' => BookBatch::factory()->create()->id]);

    $item->batch->delete();

    expect($item->refresh()->batch_id)->toBeNull();
});

test('the next batch code follows the highest batch id', function () {
    expect(BookBatch::nextCode())->toBe('BATCH-001');

    BookBatch::factory()->create();

    expect(BookBatch::nextCode())->toBe('BATCH-002');
});

test('addItems puts the new items in the given batch', function () {
    $book = Book::factory()->create();
    $batch = BookBatch::factory()->create();

    $book->addItems(2, $batch);
    $book->addItems(1);

    expect($batch->items()->count())->toBe(2)
        ->and($book->items()->whereNull('batch_id')->count())->toBe(1);
});
