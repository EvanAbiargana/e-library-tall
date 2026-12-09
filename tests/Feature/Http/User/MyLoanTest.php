<?php

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->member = User::factory()->create();
    $this->actingAs($this->member);
});

test('member can request a loan', function () {
    $book = Book::factory()->create();

    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('loans', [
        'user_id' => $this->member->id,
        'book_id' => $book->id,
        'status' => 'pending',
    ]);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'request_loan']);
});

test('requesting a loan is written to the application log', function () {
    // Mocking: Log::spy() merekam pemanggilan tanpa menulis ke file log
    Log::spy();
    $book = Book::factory()->create();

    $this->post(route('my-loans.store'), ['book_id' => $book->id]);

    Log::shouldHaveReceived('info')
        ->withArgs(fn ($message) => $message === 'loan.requested')
        ->once();
});

test('a loan request needs an existing book', function () {
    $this->post(route('my-loans.store'), ['book_id' => 9999])
        ->assertSessionHasErrors('book_id');

    $this->assertDatabaseCount('loans', 0);
});

test('the same book cannot be requested twice', function () {
    $book = Book::factory()->create();

    $this->post(route('my-loans.store'), ['book_id' => $book->id]);
    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('error');

    expect(Loan::where('user_id', $this->member->id)->count())->toBe(1);
});

test('a member can have at most 3 pending or active loans', function () {
    Loan::factory()->count(3)->for($this->member)->create();
    $fourth = Book::factory()->create();

    $this->post(route('my-loans.store'), ['book_id' => $fourth->id])
        ->assertSessionHas('error');

    expect(Loan::where('user_id', $this->member->id)->count())->toBe(3);
});

test('expired loans do not count towards the limit of 3', function () {
    Loan::factory()->count(3)->overdue()->for($this->member)->create();
    $book = Book::factory()->create();

    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('loans', ['user_id' => $this->member->id, 'book_id' => $book->id, 'status' => 'pending']);
    expect(Loan::where('user_id', $this->member->id)->where('status', 'kadaluarsa')->count())->toBe(3);
});

test('member can cancel their own pending request', function () {
    $loan = Loan::factory()->for($this->member)->create();

    $this->delete(route('my-loans.destroy', $loan))
        ->assertSessionHas('success');

    expect($loan->refresh()->status)->toBe('dibatalkan');
    $this->assertDatabaseHas('activity_logs', ['activity' => 'cancel_loan']);
});

test('a request that was already processed cannot be cancelled', function () {
    $loan = Loan::factory()->active()->for($this->member)->create();

    $this->delete(route('my-loans.destroy', $loan))
        ->assertSessionHas('error');

    expect($loan->refresh()->status)->toBe('aktif');
});

test('member cannot cancel someone else\'s request', function () {
    $loan = Loan::factory()->create();

    $this->delete(route('my-loans.destroy', $loan))->assertForbidden();

    expect($loan->refresh()->status)->toBe('pending');
});
