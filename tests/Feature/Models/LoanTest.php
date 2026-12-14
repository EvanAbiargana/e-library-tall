<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;

test('approve() activates the loan, takes a free item and sets approver and expiry', function () {
    $this->freezeSecond();
    $petugas = User::factory()->petugas()->create();
    $loan = Loan::factory()->create();
    $item = BookItem::factory()->for($loan->book)->create();

    expect($loan->approve($petugas, 7))->toBeTrue();
    $loan->refresh();

    expect($loan->status)->toBe('aktif')
        ->and($loan->book_item_id)->toBe($item->id)
        ->and($loan->duration_days)->toBe(7)
        ->and($loan->approved_by)->toBe($petugas->id)
        ->and($loan->expires_at->equalTo(now()->addDays(7)))->toBeTrue();
});

test('approve() returns false and changes nothing when no copy is free', function () {
    $loan = Loan::factory()->create();

    expect($loan->approve(User::factory()->petugas()->create(), 7))->toBeFalse();
    expect($loan->refresh()->status)->toBe('pending')
        ->and($loan->book_item_id)->toBeNull();
});

test('approve() skips copies that are on loan or damaged', function () {
    $book = Book::factory()->create();
    $held = BookItem::factory()->for($book)->create();
    BookItem::factory()->for($book)->damaged()->create();
    $free = BookItem::factory()->for($book)->create();
    Loan::factory()->active()->forItem($held)->create();
    $loan = Loan::factory()->create(['book_id' => $book->id]);

    $loan->approve(User::factory()->petugas()->create(), 7);

    expect($loan->refresh()->book_item_id)->toBe($free->id);
});

test('a copy can be taken again after its loan expired', function () {
    $book = Book::factory()->create();
    $item = BookItem::factory()->for($book)->create();
    Loan::factory()->expired()->forItem($item)->create();
    $loan = Loan::factory()->create(['book_id' => $book->id]);

    expect($loan->approve(User::factory()->petugas()->create(), 7))->toBeTrue()
        ->and($loan->refresh()->book_item_id)->toBe($item->id);
});

test('expireOverdue() only expires active loans past their deadline', function () {
    $overdue = Loan::factory()->overdue()->create();
    $stillActive = Loan::factory()->active()->create();
    $pending = Loan::factory()->create();

    $count = Loan::expireOverdue();

    expect($count)->toBe(1)
        ->and($overdue->refresh()->status)->toBe('kadaluarsa')
        ->and($stillActive->refresh()->status)->toBe('aktif')
        ->and($pending->refresh()->status)->toBe('pending');
});

test('an active loan expires once time travels past its deadline', function () {
    $loan = Loan::factory()->active(3)->create();

    $this->travel(4)->days();
    Loan::expireOverdue();

    expect($loan->refresh()->status)->toBe('kadaluarsa');
});

test('filterReport() filters by status', function () {
    Loan::factory()->count(2)->create();
    Loan::factory()->active()->create();

    expect(Loan::filterReport('pending', null, null)->count())->toBe(2)
        ->and(Loan::filterReport('aktif', null, null)->count())->toBe(1)
        ->and(Loan::filterReport(null, null, null)->count())->toBe(3);
});

test('filterReport() filters by date range', function () {
    Loan::factory()->create(['requested_at' => '2026-01-10 10:00:00']);
    Loan::factory()->create(['requested_at' => '2026-02-10 10:00:00']);
    Loan::factory()->create(['requested_at' => '2026-03-10 10:00:00']);

    expect(Loan::filterReport(null, '2026-02-01', '2026-02-28')->count())->toBe(1)
        ->and(Loan::filterReport(null, '2026-02-01', null)->count())->toBe(2)
        ->and(Loan::filterReport(null, null, '2026-02-28')->count())->toBe(2);
});
