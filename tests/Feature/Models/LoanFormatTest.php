<?php

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;

test('baca online tidak memakai eksemplar fisik', function () {
    $book = Book::factory()->create(['type' => 'keduanya', 'digital_slots' => 1]);
    $petugas = User::factory()->create(['role' => 'petugas']);
    $loan = Loan::factory()->create(['book_id' => $book->id, 'format' => 'digital', 'status' => 'pending']);

    expect($loan->approve($petugas, 7))->toBeTrue()
        ->and($loan->book_item_id)->toBeNull()
        ->and($loan->isReadable())->toBeTrue();
});

test('slot digital dibatasi', function () {
    $book = Book::factory()->create(['type' => 'digital', 'digital_slots' => 1]);
    $petugas = User::factory()->create(['role' => 'petugas']);
    [$first, $second] = Loan::factory()->count(2)->create(['book_id' => $book->id, 'status' => 'pending']);

    expect($first->approve($petugas, 3))->toBeTrue()
        ->and($second->approve($petugas, 3))->toBeFalse();

    $this->travel(4)->days();

    expect($second->approve($petugas, 3))->toBeTrue();
});

test('anggota bisa memilih baca online saat eksemplar habis', function () {
    $book = Book::factory()->create(['type' => 'keduanya']);
    $user = User::factory()->create(['role' => 'user']);

    $this->actingAs($user)->post(route('my-loans.store'), ['book_id' => $book->id, 'format' => 'digital']);

    expect($user->loans()->where('format', 'digital')->exists())->toBeTrue();
});
