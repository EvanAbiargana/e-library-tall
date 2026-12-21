<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\Log;

function bookWithItems(int $copies = 1): Book
{
    $book = Book::factory()->create();
    $book->addItems($copies);

    return $book;
}

beforeEach(function () {
    $this->member = User::factory()->create();
    $this->actingAs($this->member);
});

test('member can request a loan', function () {
    $book = bookWithItems();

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
    $book = bookWithItems();

    $this->post(route('my-loans.store'), ['book_id' => $book->id]);

    Log::shouldHaveReceived('info')
        ->withArgs(fn ($message) => $message === 'loan.requested')
        ->once();
});

test('a soft-deleted book is rejected with a clear message and no error log', function () {
    Log::spy();
    $book = bookWithItems();
    $book->delete();

    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHasErrors('book_id')
        ->assertSessionHas('error', __('Buku ini sudah tidak tersedia.'));

    $this->assertDatabaseCount('loans', 0);
    Log::shouldNotHaveReceived('error');
});

test('a loan request needs an existing book', function () {
    $this->post(route('my-loans.store'), ['book_id' => 9999])
        ->assertSessionHasErrors('book_id');

    $this->assertDatabaseCount('loans', 0);
});

test('the same book cannot be requested twice', function () {
    $book = bookWithItems();

    $this->post(route('my-loans.store'), ['book_id' => $book->id]);
    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('error');

    expect(Loan::where('user_id', $this->member->id)->count())->toBe(1);
});

test('a member can have at most 3 pending or active loans', function () {
    Loan::factory()->count(3)->for($this->member)->create();
    $fourth = bookWithItems();

    $this->post(route('my-loans.store'), ['book_id' => $fourth->id])
        ->assertSessionHas('error');

    expect(Loan::where('user_id', $this->member->id)->count())->toBe(3);
});

test('expired loans do not count towards the limit of 3', function () {
    Loan::factory()->count(3)->overdue()->for($this->member)->create();
    $book = bookWithItems();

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

test('a request is rejected when every copy is on loan', function () {
    $book = bookWithItems(2);
    foreach ($book->items as $item) {
        Loan::factory()->active()->forItem($item)->create();
    }

    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('error');

    expect(Loan::where('user_id', $this->member->id)->count())->toBe(0);
});

test('a request is accepted while at least one copy is free', function () {
    $book = bookWithItems(2);
    Loan::factory()->active()->forItem($book->items->first())->create();

    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('loans', ['user_id' => $this->member->id, 'book_id' => $book->id, 'status' => 'pending']);
});

test('a copy that is back after its loan ran out can be requested again', function () {
    $book = bookWithItems(1);
    Loan::factory()->overdue()->forItem($book->items->first())->create();

    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('success');
});

test('a request is rejected when the book has no copies yet', function () {
    $book = Book::factory()->create();

    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('error');

    $this->assertDatabaseCount('loans', 0);
});

test('damaged and lost copies cannot be requested', function () {
    $book = Book::factory()->create();
    BookItem::factory()->damaged()->for($book)->create();
    BookItem::factory()->lost()->for($book)->create();

    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('error');

    $this->assertDatabaseCount('loans', 0);
});

test('pending requests of other members do not use up a copy', function () {
    $book = bookWithItems(1);
    Loan::factory()->create(['book_id' => $book->id]);

    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('success');
});

test('a member with an unpaid fine cannot request a loan', function () {
    $oldItem = BookItem::factory()->for(Book::factory())->create();
    Loan::factory()->returned()->forItem($oldItem)->for($this->member)->create(['fine_late' => 3000, 'fine_damage' => 2000]);
    $book = bookWithItems();

    $this->post(route('my-loans.store'), ['book_id' => $book->id])
        ->assertSessionHas('error', __('Anda masih punya denda belum lunas :amount. Lunasi dulu ke petugas sebelum meminjam lagi.', ['amount' => 'Rp 5.000']));

    $this->assertDatabaseMissing('loans', ['user_id' => $this->member->id, 'book_id' => $book->id]);
});

test('a lost book fine also blocks new requests', function () {
    $oldItem = BookItem::factory()->for(Book::factory())->create();
    Loan::factory()->returned()->forItem($oldItem)->for($this->member)->create(['lost_at' => now(), 'fine_lost' => 50000]);
    $book = bookWithItems();

    $this->post(route('my-loans.store'), ['book_id' => $book->id])->assertSessionHas('error');

    $this->assertDatabaseMissing('loans', ['user_id' => $this->member->id, 'book_id' => $book->id]);
});

test('a member whose fines are all paid can request a loan again', function () {
    $oldItem = BookItem::factory()->for(Book::factory())->create();
    Loan::factory()->returned()->forItem($oldItem)->for($this->member)->create(['fine_late' => 3000, 'fine_paid_at' => now()]);
    $book = bookWithItems();

    $this->post(route('my-loans.store'), ['book_id' => $book->id])->assertSessionHas('success');

    $this->assertDatabaseHas('loans', ['user_id' => $this->member->id, 'book_id' => $book->id, 'status' => 'pending']);
});

test('the unpaid fine of another member does not block me', function () {
    $other = User::factory()->create();
    $oldItem = BookItem::factory()->for(Book::factory())->create();
    Loan::factory()->returned()->forItem($oldItem)->for($other)->create(['fine_late' => 3000]);
    $book = bookWithItems();

    $this->post(route('my-loans.store'), ['book_id' => $book->id])->assertSessionHas('success');
});
