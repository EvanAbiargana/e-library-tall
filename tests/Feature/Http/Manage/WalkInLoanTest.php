<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;

function walkInBook(int $copies = 1, array $attributes = []): Book
{
    $book = Book::factory()->create($attributes);
    $book->addItems($copies);

    return $book;
}

function walkInPayload(User $member, Book $book, array $overrides = []): array
{
    // Kode eksemplar yang dipindai petugas; default eksemplar pertama buku itu
    $code = $book->items()->withTrashed()->orderBy('id')->value('code') ?? 'BK-00000-00';

    return array_merge(['user_id' => $member->id, 'item_code' => $code, 'duration_days' => 7], $overrides);
}

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create();
    $this->member = User::factory()->create();
    $this->actingAs($this->petugas);
});

test('only staff can use the walk-in loan page', function () {
    $this->actingAs($this->member)->get(route('manage.walk-in.create'))->assertForbidden();
    $this->actingAs($this->member)->post(route('manage.walk-in.store'), [])->assertForbidden();
});

test('the page asks for a scannable copy code instead of a book list', function () {
    walkInBook(1, ['title' => 'Buku Bebas']);

    $this->get(route('manage.walk-in.create'))
        ->assertOk()
        ->assertSee('item_code')
        ->assertDontSee('Buku Bebas');
});

test('the loan uses the exact copy that was scanned, not the one the system would pick', function () {
    $book = walkInBook(3);
    $third = $book->items()->orderByDesc('id')->first();

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book, ['item_code' => $third->code]))
        ->assertSessionHas('success');

    $loan = Loan::where('user_id', $this->member->id)->firstOrFail();

    expect($loan->book_item_id)->toBe($third->id)
        ->and($loan->book_id)->toBe($book->id);
});

test('the scanned code is trimmed and case insensitive', function () {
    $book = walkInBook(1);
    $item = $book->items()->first();

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book, ['item_code' => '  '.strtolower($item->code).'  ']))
        ->assertSessionHas('success');

    expect(Loan::where('user_id', $this->member->id)->value('book_item_id'))->toBe($item->id);
});

test('an unknown copy code is refused', function () {
    $book = walkInBook(1);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book, ['item_code' => 'BK-99999-99']))
        ->assertSessionHas('error');

    $this->assertDatabaseCount('loans', 0);
});

test('the copy code is required', function () {
    $book = walkInBook(1);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book, ['item_code' => '']))
        ->assertSessionHasErrors('item_code');

    $this->assertDatabaseCount('loans', 0);
});

test('a copy that another member already holds is refused', function () {
    $book = walkInBook(2);
    $held = $book->items()->orderBy('id')->first();
    Loan::factory()->active()->handedOver()->forItem($held)->create(['book_id' => $book->id]);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book, ['item_code' => $held->code]))
        ->assertSessionHas('error');

    expect(Loan::where('user_id', $this->member->id)->count())->toBe(0);
});

test('petugas records a loan that is active and already handed over', function () {
    $book = walkInBook(2);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book, ['duration_days' => 14]))
        ->assertRedirect(route('manage.circulation.index'))
        ->assertSessionHas('success');

    $loan = Loan::where('user_id', $this->member->id)->firstOrFail();

    expect($loan->status)->toBe('aktif')
        ->and($loan->book_id)->toBe($book->id)
        ->and($loan->book_item_id)->not->toBeNull()
        ->and($loan->duration_days)->toBe(14)
        ->and($loan->approved_by)->toBe($this->petugas->id)
        ->and($loan->handed_over_by)->toBe($this->petugas->id)
        ->and($loan->handed_over_at)->not->toBeNull()
        ->and($loan->returned_at)->toBeNull()
        ->and($loan->isBorrowed())->toBeTrue()
        ->and((int) round(now()->diffInDays($loan->expires_at, false)))->toBe(14);

    $this->assertDatabaseHas('activity_logs', ['activity' => 'walk_in_loan', 'user_id' => $this->petugas->id, 'book_id' => $book->id]);
});

test('the copy handed over is no longer free and shows at the desk', function () {
    $book = walkInBook(1);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book));

    expect($book->items()->free()->count())->toBe(0)
        ->and(Loan::borrowed()->count())->toBe(1);

    $this->get(route('manage.circulation.index'))->assertSee($book->title);
});

test('an admin can also record a walk-in loan', function () {
    $this->actingAs(User::factory()->admin()->create());
    $book = walkInBook(1);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book))->assertSessionHas('success');

    $this->assertDatabaseHas('loans', ['user_id' => $this->member->id, 'status' => 'aktif']);
});

test('a digital only book cannot be lent at the desk', function () {
    $book = Book::factory()->digitalOnly()->create();

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book, ['item_code' => 'BK-00000-01']))->assertSessionHas('error');

    $this->assertDatabaseCount('loans', 0);
});

test('a book whose only copy is on loan is refused', function () {
    $book = walkInBook(1);
    Loan::factory()->active()->handedOver()->forItem($book->items()->first())->create(['book_id' => $book->id]);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book))->assertSessionHas('error');

    expect(Loan::where('user_id', $this->member->id)->count())->toBe(0);
});

test('a damaged copy is not lent', function () {
    $book = walkInBook(1);
    $book->items()->update(['status' => 'rusak']);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book))->assertSessionHas('error');

    $this->assertDatabaseCount('loans', 0);
});

test('a member cannot go over 3 pending or active loans', function () {
    Loan::factory()->count(3)->for($this->member)->create();
    $book = walkInBook(1);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book))->assertSessionHas('error');

    expect(Loan::where('user_id', $this->member->id)->count())->toBe(3);
});

test('the same book cannot be lent twice to one member', function () {
    $book = walkInBook(2);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book))->assertSessionHas('success');
    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book))->assertSessionHas('error');

    expect(Loan::where('user_id', $this->member->id)->count())->toBe(1);
});

test('a member with an unpaid fine cannot borrow at the desk either', function () {
    $oldItem = BookItem::factory()->for(Book::factory())->create();
    Loan::factory()->returned()->forItem($oldItem)->for($this->member)->create(['fine_late' => 4000]);
    $book = walkInBook(1);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book))
        ->assertSessionHas('error', __('Anggota ini masih punya denda belum lunas :amount. Denda harus dilunasi dulu.', ['amount' => 'Rp 4.000']));

    expect(Loan::where('book_id', $book->id)->count())->toBe(0);
});

test('only an active member account can borrow', function (callable $makeUser) {
    $user = $makeUser();
    $book = walkInBook(1);

    $this->post(route('manage.walk-in.store'), walkInPayload($user, $book))->assertSessionHasErrors('user_id');

    $this->assertDatabaseCount('loans', 0);
})->with([
    'inactive member' => [fn () => User::factory()->create(['is_active' => false])],
    'a staff account' => [fn () => User::factory()->petugas()->create()],
    'a deleted member' => [fn () => tap(User::factory()->create())->delete()],
]);

test('the duration must be 3, 7 or 14 days', function () {
    $book = walkInBook(1);

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book, ['duration_days' => 30]))
        ->assertSessionHasErrors('duration_days');

    $this->assertDatabaseCount('loans', 0);
});

test('a deleted book cannot be lent', function () {
    $book = walkInBook(1);
    $code = $book->items()->value('code');
    $book->delete();

    $this->post(route('manage.walk-in.store'), walkInPayload($this->member, $book, ['item_code' => $code]))->assertSessionHas('error');

    $this->assertDatabaseCount('loans', 0);
});
