<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Rules\Isbn;

test('the book type decides what a book has', function (string $type, bool $physical, bool $digital) {
    $book = Book::factory()->make(['type' => $type]);

    expect($book->hasPhysical())->toBe($physical)
        ->and($book->hasDigital())->toBe($digital);
})->with([
    'fisik' => ['fisik', true, false],
    'digital' => ['digital', false, true],
    'keduanya' => ['keduanya', true, true],
]);

test('every type has a label', function () {
    foreach (Book::TYPES as $type) {
        expect(Book::typeLabel($type))->not->toBe('');
    }
});

test('a digital book is always available even without copies', function () {
    $book = Book::factory()->digitalOnly()->create();

    expect(Book::withStock()->find($book->id)->isAvailable())->toBeTrue();
});

test('a physical book is available only while a copy is free', function () {
    $book = Book::factory()->physicalOnly()->create();

    expect(Book::withStock()->find($book->id)->isAvailable())->toBeFalse();

    BookItem::factory()->for($book)->create();

    expect(Book::withStock()->find($book->id)->isAvailable())->toBeTrue();
});

test('the factory builds valid isbns and the default type keeps old behaviour', function () {
    $book = Book::factory()->create();

    expect($book->type)->toBe('keduanya')
        ->and(Isbn::isValid((string) $book->isbn))->toBeTrue();
});
