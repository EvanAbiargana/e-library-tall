<?php

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use App\Support\LoanAnalytics;

test('approving a loan for a digital book needs no copy', function () {
    $this->actingAs(User::factory()->petugas()->create());
    $loan = Loan::factory()->create(['book_id' => Book::factory()->digitalOnly()->create()->id, 'status' => 'pending']);

    $this->put(route('manage.loans.update', $loan), ['action' => 'approve', 'duration_days' => 7])
        ->assertSessionHas('success');

    $loan->refresh();

    expect($loan->status)->toBe('aktif')
        ->and($loan->book_item_id)->toBeNull()
        ->and($loan->isReadable())->toBeTrue();
});

test('a loan for a book with copies still needs a free copy', function () {
    $this->actingAs(User::factory()->petugas()->create());
    $loan = Loan::factory()->create(['book_id' => Book::factory()->create()->id, 'status' => 'pending']);

    $this->put(route('manage.loans.update', $loan), ['action' => 'approve', 'duration_days' => 7])
        ->assertSessionHas('error');

    expect($loan->refresh()->status)->toBe('pending');
});

test('a member can request a digital book that has no copies', function () {
    $member = User::factory()->create();
    $book = Book::factory()->digitalOnly()->create();

    $this->actingAs($member)->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('loans', ['user_id' => $member->id, 'book_id' => $book->id, 'status' => 'pending']);
});

test('a physical-only book has no online reader', function () {
    $member = User::factory()->create();
    $book = Book::factory()->physicalOnly()->create();
    $loan = Loan::factory()->active()->for($member)->create(['book_id' => $book->id]);

    $this->actingAs($member)->get(route('read.show', $loan))
        ->assertRedirect(route('my-loans.index'))
        ->assertSessionHas('error');

    $this->get(route('read.stream', $loan))->assertForbidden();
});

test('analytics do not list a digital book as out of stock', function () {
    $digital = Book::factory()->digitalOnly()->create();
    $physical = Book::factory()->create(['title' => 'Buku Fisik Habis']);
    Loan::factory()->create(['book_id' => $digital->id, 'status' => 'pending']);
    Loan::factory()->create(['book_id' => $physical->id, 'status' => 'pending']);

    $waiting = LoanAnalytics::lastDays(30)->waitingForStock();

    expect($waiting)->toHaveCount(1)
        ->and($waiting->first()->title)->toBe('Buku Fisik Habis');
});

test('the home page offers a digital book to borrow even without copies', function () {
    Book::factory()->digitalOnly()->create();

    $this->actingAs(User::factory()->create())->get(route('home'))
        ->assertOk()
        ->assertSee('name="book_id"', false);
});

test('the home page can search by isbn', function () {
    Book::factory()->create(['title' => 'Cari Lewat ISBN', 'isbn' => '9783161484100']);
    Book::factory()->create(['title' => 'Buku Lain']);

    $this->get(route('home', ['search' => '9783161484100']))
        ->assertOk()
        ->assertSee('Cari Lewat ISBN')
        ->assertDontSee('Buku Lain');
});
