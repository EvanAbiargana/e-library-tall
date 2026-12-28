<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;

test('buku yang tidak diambil hangus dan eksemplarnya bebas', function () {
    $this->travelTo('2026-12-28 09:00'); // Senin
    $book = Book::factory()->create();
    BookItem::factory()->for($book)->create();
    $loan = Loan::factory()->create(['book_id' => $book->id]);
    $loan->approve(User::factory()->petugas()->create(), 14);

    expect($loan->pickup_deadline->format('Y-m-d'))->toBe('2026-12-30')
        ->and($loan->isReserved())->toBeTrue();

    $this->travelTo('2026-12-31 00:01');
    Loan::expireOverdue();

    expect($loan->refresh()->status)->toBe('kadaluarsa')
        ->and(Book::withStock()->find($book->id)->canBorrow('fisik'))->toBeTrue();
});

test('anggota yang terlambat tidak bisa mengajukan pinjaman', function () {
    $member = User::factory()->create();
    $item = BookItem::factory()->create();
    Loan::factory()->overdue()->forItem($item)->for($member)->create(['handed_over_at' => now()->subDays(9)]);

    $this->actingAs($member)
        ->post(route('my-loans.store'), ['book_id' => Book::factory()->create()->id, 'format' => 'digital'])
        ->assertSessionHas('error');

    expect($member->loans()->count())->toBe(1);
});
