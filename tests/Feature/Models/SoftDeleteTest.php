<?php

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;
use App\Support\LoanAnalytics;
use Carbon\CarbonImmutable;

test('loan history still shows the member, book, and item after they are deleted', function () {
    $item = BookItem::factory()->create(['code' => 'BK-00001-01']);
    $loan = Loan::factory()->active()->create(['book_id' => $item->book_id, 'book_item_id' => $item->id]);
    $title = $item->book->title;
    $name = $loan->user->name;

    $loan->user->delete();
    $item->delete();
    $item->book->delete();

    $loan = Loan::findOrFail($loan->id);

    expect($loan->user->name)->toBe($name)
        ->and($loan->book->title)->toBe($title)
        ->and($loan->bookItem->code)->toBe('BK-00001-01');
});

test('a deleted member can no longer be found as a normal user', function () {
    $user = User::factory()->create();

    $user->delete();

    expect(User::find($user->id))->toBeNull()
        ->and(User::withTrashed()->find($user->id))->not->toBeNull();
});

test('items of a deleted book do not count as stock', function () {
    $book = Book::factory()->create();
    BookItem::factory()->count(2)->for($book)->create();

    expect(BookItem::usable()->count())->toBe(2);

    $book->delete();

    expect(BookItem::usable()->count())->toBe(0)
        ->and(BookItem::free()->count())->toBe(0);
});

test('restoring a book brings back its items, but not items deleted earlier on their own', function () {
    $book = Book::factory()->create();
    $kept = BookItem::factory()->for($book)->create();
    $removedEarlier = BookItem::factory()->for($book)->create();

    $this->travel(-2)->days();
    $removedEarlier->delete();
    $this->travelBack();

    $book->delete();
    $book->refresh();
    $book->restore();

    expect(BookItem::find($kept->id))->not->toBeNull()
        ->and(BookItem::find($removedEarlier->id))->toBeNull();
});

test('a deleted item keeps its code, so a new item never reuses it', function () {
    $book = Book::factory()->create();
    $first = $book->addItems(2);

    $first->last()->delete();

    $new = $book->addItems(1)->first();

    expect($new->code)->not->toBe($first->last()->code)
        ->and($new->code)->toBe(sprintf('BK-%05d-03', $book->id));
});

test('the activity log still shows the book it was about after the book is deleted', function () {
    $book = Book::factory()->create();
    ActivityLog::record('read_book', 'Membaca buku', $book->id);

    $book->delete();

    expect(ActivityLog::first()->book->is($book))->toBeTrue();
});

test('popular books still lists a book that was deleted after being borrowed', function () {
    $book = Book::factory()->create(['title' => 'Buku Lama']);
    Loan::factory()->create(['book_id' => $book->id, 'requested_at' => '2026-03-05 10:00:00']);

    $book->delete();

    $analytics = new LoanAnalytics(
        CarbonImmutable::parse('2026-03-01')->startOfDay(),
        CarbonImmutable::parse('2026-03-10')->endOfDay(),
    );

    expect($analytics->popularBooks()->pluck('title')->all())->toBe(['Buku Lama']);
});
