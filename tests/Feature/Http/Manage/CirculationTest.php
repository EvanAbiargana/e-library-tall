<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;

function circulationItem(array $book = [], array $item = []): BookItem
{
    return BookItem::factory()->for(Book::factory()->create($book))->create($item);
}

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create();
    $this->actingAs($this->petugas);
});

test('only staff can open the circulation desk', function () {
    $this->actingAs(User::factory()->create())->get(route('manage.circulation.index'))->assertForbidden();
});

test('the desk lists copies waiting for pickup and copies on loan', function () {
    Loan::factory()->active()->forItem(circulationItem(['title' => 'Buku Menunggu']))->create();
    Loan::factory()->active()->handedOver()->forItem(circulationItem(['title' => 'Buku Dipinjam']))->create();

    $this->get(route('manage.circulation.index'))
        ->assertOk()
        ->assertSee('Buku Menunggu')
        ->assertSee('Buku Dipinjam');
});

test('searching a code shows the copy and who holds it, ignoring letter case', function () {
    $item = circulationItem(['title' => 'Buku Dicari'], ['code' => 'BK-77777-01']);
    $loan = Loan::factory()->active()->forItem($item)->create();

    $this->get(route('manage.circulation.index', ['code' => 'bk-77777-01']))
        ->assertOk()
        ->assertSee('Buku Dicari')
        ->assertSee($loan->user->email)
        ->assertSee(route('manage.circulation.handover', $loan), false);
});

test('a copy on loan offers the return form with its condition', function () {
    $item = circulationItem([], ['code' => 'BK-77777-02']);
    $loan = Loan::factory()->active()->handedOver()->forItem($item)->create();

    $this->get(route('manage.circulation.index', ['code' => 'BK-77777-02']))
        ->assertOk()
        ->assertSee(route('manage.circulation.return', $loan), false)
        ->assertSee('name="condition"', false);
});

test('an unknown code says so', function () {
    $this->get(route('manage.circulation.index', ['code' => 'TIDAK-ADA']))
        ->assertOk()
        ->assertSee(__('Kode eksemplar tidak ditemukan.'));
});

test('a copy that is not on loan says so', function () {
    circulationItem([], ['code' => 'BK-77777-03']);

    $this->get(route('manage.circulation.index', ['code' => 'BK-77777-03']))
        ->assertOk()
        ->assertSee(__('Eksemplar ini tidak sedang dipinjam.'));
});

test('petugas can hand over a reserved copy and the loan period starts at the handover', function () {
    $this->freezeSecond();
    $loan = Loan::factory()->active(7)->forItem(circulationItem())->create();
    $loan->update(['expires_at' => now()->addDays(2)]);

    $this->post(route('manage.circulation.handover', $loan))
        ->assertRedirect(route('manage.circulation.index'))
        ->assertSessionHas('success');

    $loan->refresh();

    expect($loan->handed_over_at->equalTo(now()))->toBeTrue()
        ->and($loan->handed_over_by)->toBe($this->petugas->id)
        ->and($loan->expires_at->equalTo(now()->addDays(7)))->toBeTrue()
        ->and($loan->isBorrowed())->toBeTrue();
    $this->assertDatabaseHas('activity_logs', ['activity' => 'handover_loan']);
});

test('a copy cannot be handed over twice', function () {
    $loan = Loan::factory()->active()->handedOver()->forItem(circulationItem())->create();

    $this->post(route('manage.circulation.handover', $loan))->assertSessionHas('error');
});

test('a loan without a physical copy cannot be handed over', function () {
    $loan = Loan::factory()->active()->create(['book_id' => Book::factory()->digitalOnly()->create()->id]);

    $this->post(route('manage.circulation.handover', $loan))->assertSessionHas('error');

    expect($loan->refresh()->handed_over_at)->toBeNull();
});

test('a reservation that has lapsed cannot be handed over', function () {
    $loan = Loan::factory()->overdue()->forItem(circulationItem())->create();

    $this->post(route('manage.circulation.handover', $loan))->assertSessionHas('error');

    expect($loan->refresh()->handed_over_at)->toBeNull();
});

test('returning a copy ends the loan, frees the copy and records its condition', function () {
    $this->freezeSecond();
    $item = circulationItem();
    $loan = Loan::factory()->active(7)->handedOver()->forItem($item)->create();

    $this->post(route('manage.circulation.return', $loan), ['condition' => 'rusak_ringan'])
        ->assertRedirect(route('manage.circulation.index'))
        ->assertSessionHas('success');

    $loan->refresh();
    $item->refresh();

    expect($loan->status)->toBe('kadaluarsa')
        ->and($loan->returned_at->equalTo(now()))->toBeTrue()
        ->and($loan->returned_by)->toBe($this->petugas->id)
        ->and($loan->expires_at->equalTo(now()))->toBeTrue()
        ->and($item->condition)->toBe('rusak_ringan')
        ->and($item->status)->toBe('tersedia')
        ->and(BookItem::free()->whereKey($item->id)->exists())->toBeTrue();
    $this->assertDatabaseHas('activity_logs', ['activity' => 'return_loan']);
});

test('a late return keeps the due date and reports the delay', function () {
    $this->freezeSecond();
    $loan = Loan::factory()->overdue()->handedOver(now()->subDays(8))->forItem(circulationItem())->create();
    $due = $loan->expires_at->copy();

    $this->post(route('manage.circulation.return', $loan), ['condition' => 'baik'])
        ->assertSessionHas('success', fn (string $message) => str_contains($message, __('Terlambat :days hari.', ['days' => 1])));

    $loan->refresh();

    expect($loan->status)->toBe('kadaluarsa')
        ->and($loan->expires_at->equalTo($due))->toBeTrue()
        ->and($loan->returned_at->greaterThan($loan->expires_at))->toBeTrue();
});

test('a heavily damaged copy is marked damaged and cannot be borrowed again', function () {
    $item = circulationItem();
    $loan = Loan::factory()->active()->handedOver()->forItem($item)->create();

    $this->post(route('manage.circulation.return', $loan), ['condition' => 'rusak_berat'])
        ->assertSessionHas('success');

    expect($item->refresh()->status)->toBe('rusak')
        ->and($item->condition)->toBe('rusak_berat')
        ->and(BookItem::free()->whereKey($item->id)->exists())->toBeFalse();
});

test('an unknown condition is rejected and nothing changes', function () {
    $loan = Loan::factory()->active()->handedOver()->forItem(circulationItem())->create();

    $this->post(route('manage.circulation.return', $loan), ['condition' => 'bagus'])
        ->assertSessionHasErrors('condition');

    expect($loan->refresh()->status)->toBe('aktif')
        ->and($loan->returned_at)->toBeNull();
});

test('a copy that was not handed over cannot be returned', function () {
    $loan = Loan::factory()->active()->forItem(circulationItem())->create();

    $this->post(route('manage.circulation.return', $loan), ['condition' => 'baik'])
        ->assertSessionHas('error');

    expect($loan->refresh()->status)->toBe('aktif');
});

test('an overdue copy stays on loan until it is returned', function () {
    $item = circulationItem();
    $loan = Loan::factory()->overdue()->handedOver(now()->subDays(8))->forItem($item)->create();

    Loan::expireOverdue();

    expect($loan->refresh()->status)->toBe('aktif')
        ->and($loan->isOverdue())->toBeTrue()
        ->and($loan->daysLate())->toBeGreaterThanOrEqual(1)
        ->and(BookItem::free()->whereKey($item->id)->exists())->toBeFalse();
});

test('a reservation that was never picked up expires and frees the copy', function () {
    $item = circulationItem();
    $loan = Loan::factory()->overdue()->forItem($item)->create();

    Loan::expireOverdue();

    expect($loan->refresh()->status)->toBe('kadaluarsa')
        ->and(BookItem::free()->whereKey($item->id)->exists())->toBeTrue();
});

test('overriding a loan back to pending clears the handover', function () {
    $this->actingAs(User::factory()->admin()->create());
    $loan = Loan::factory()->active()->handedOver()->forItem(circulationItem())->create();

    $this->put(route('admin.loans.override', $loan), ['status' => 'pending', 'reason' => 'Salah input petugas'])
        ->assertSessionHas('success');

    $loan->refresh();

    expect($loan->status)->toBe('pending')
        ->and($loan->handed_over_at)->toBeNull()
        ->and($loan->book_item_id)->toBeNull();
});
