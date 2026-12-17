<?php

use App\Models\Book;
use App\Models\BookBatch;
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

test('a late return records the late fine per day', function () {
    $this->freezeSecond();
    config(['library.fine.late_per_day' => 1000]);
    $loan = Loan::factory()->overdue()->handedOver(now()->subDays(8))->forItem(circulationItem())->create();
    $expected = 1000 * (int) ceil($loan->expires_at->diffInHours(now(), true) / 24);

    $this->post(route('manage.circulation.return', $loan), ['condition' => 'baik'])
        ->assertSessionHas('success', fn (string $message) => str_contains($message, BookBatch::formatRupiah($expected)));

    $loan->refresh();

    expect($expected)->toBeGreaterThan(0)
        ->and($loan->fine_late)->toBe($expected)
        ->and($loan->fine_damage)->toBe(0)
        ->and($loan->fine_paid_at)->toBeNull();
});

test('a copy returned damaged records the damage fine', function () {
    config(['library.fine.damage' => ['baru' => 0, 'baik' => 0, 'rusak_ringan' => 5000, 'rusak_berat' => 25000]]);
    $loan = Loan::factory()->active()->handedOver()->forItem(circulationItem([], ['condition' => 'baik']))->create();

    $this->post(route('manage.circulation.return', $loan), ['condition' => 'rusak_berat']);

    $loan->refresh();

    expect($loan->fine_damage)->toBe(25000)
        ->and($loan->fine_late)->toBe(0)
        ->and($loan->totalFine())->toBe(25000)
        ->and($loan->hasUnpaidFine())->toBeTrue();
});

test('damage that already existed before the loan is not fined again', function () {
    $loan = Loan::factory()->active()->handedOver()->forItem(circulationItem([], ['condition' => 'rusak_ringan']))->create();

    $this->post(route('manage.circulation.return', $loan), ['condition' => 'rusak_ringan']);

    expect($loan->refresh()->fine_damage)->toBe(0)
        ->and($loan->hasUnpaidFine())->toBeFalse();
});

test('a return on time in good condition has no fine', function () {
    $loan = Loan::factory()->active()->handedOver()->forItem(circulationItem([], ['condition' => 'baik']))->create();

    $this->post(route('manage.circulation.return', $loan), ['condition' => 'baik']);

    expect($loan->refresh()->totalFine())->toBe(0);
});

test('a borrowed copy reported lost closes the loan, marks the copy lost and fines the replacement cost', function () {
    config(['library.fine.lost' => 100000]);
    $item = circulationItem([], ['condition' => 'baik']);
    $loan = Loan::factory()->active()->handedOver()->forItem($item)->create();

    $this->post(route('manage.circulation.lost', $loan))
        ->assertRedirect(route('manage.circulation.index'))
        ->assertSessionHas('success', fn (string $message) => str_contains($message, BookBatch::formatRupiah(100000)));

    $loan->refresh();

    expect($loan->isLost())->toBeTrue()
        ->and($loan->status)->toBe('kadaluarsa')
        ->and($loan->returned_at)->not->toBeNull()
        ->and($loan->fine_lost)->toBe(100000)
        ->and($loan->fine_damage)->toBe(0)
        ->and($loan->totalFine())->toBe(100000)
        ->and($loan->hasUnpaidFine())->toBeTrue()
        ->and($item->refresh()->status)->toBe('hilang')
        ->and($item->logs()->where('event', 'lost')->where('loan_id', $loan->id)->exists())->toBeTrue()
        ->and(Book::find($item->book_id)->items()->free()->count())->toBe(0);
});

test('the lost fine uses the batch purchase price when there is one', function () {
    config(['library.fine.lost' => 100000]);
    $batch = BookBatch::factory()->create(['unit_price' => 75000]);
    $item = circulationItem([], ['batch_id' => $batch->id]);
    $loan = Loan::factory()->active()->handedOver()->forItem($item)->create();

    $this->post(route('manage.circulation.lost', $loan));

    expect($loan->refresh()->fine_lost)->toBe(75000);
});

test('a copy lost after the due date also carries the late fine', function () {
    $this->freezeSecond();
    config(['library.fine.late_per_day' => 1000, 'library.fine.lost' => 50000]);
    $loan = Loan::factory()->overdue()->handedOver(now()->subDays(8))->forItem(circulationItem())->create();
    $late = 1000 * (int) ceil($loan->expires_at->diffInHours(now(), true) / 24);

    $this->post(route('manage.circulation.lost', $loan));

    $loan->refresh();

    expect($late)->toBeGreaterThan(0)
        ->and($loan->fine_late)->toBe($late)
        ->and($loan->totalFine())->toBe($late + 50000);
});

test('a copy that is not on loan cannot be marked lost', function () {
    $reserved = Loan::factory()->active()->forItem(circulationItem())->create();
    $returned = Loan::factory()->active()->handedOver()->returned()->forItem(circulationItem())->create();

    foreach ([$reserved, $returned] as $loan) {
        $this->post(route('manage.circulation.lost', $loan))->assertSessionHas('error');

        expect($loan->refresh()->isLost())->toBeFalse()
            ->and($loan->fine_lost)->toBe(0);
    }
});

test('marking lost cannot be done twice', function () {
    $loan = Loan::factory()->active()->handedOver()->forItem(circulationItem())->create();

    $this->post(route('manage.circulation.lost', $loan));
    $this->post(route('manage.circulation.lost', $loan))->assertSessionHas('error');

    expect($loan->refresh()->fine_lost)->toBe((int) config('library.fine.lost'));
});

test('members cannot mark a copy lost', function () {
    $loan = Loan::factory()->active()->handedOver()->forItem(circulationItem())->create();

    $this->actingAs(User::factory()->create())
        ->post(route('manage.circulation.lost', $loan))
        ->assertForbidden();
});

test('searching a borrowed copy offers the lost button, a reserved one does not', function () {
    $borrowed = circulationItem([], ['code' => 'BK-88888-01']);
    $reserved = circulationItem([], ['code' => 'BK-88888-02']);
    Loan::factory()->active()->handedOver()->forItem($borrowed)->create();
    Loan::factory()->active()->forItem($reserved)->create();

    $borrowedLoan = Loan::where('book_item_id', $borrowed->id)->first();
    $reservedLoan = Loan::where('book_item_id', $reserved->id)->first();

    $this->get(route('manage.circulation.index', ['code' => 'BK-88888-01']))->assertOk()->assertSee(route('manage.circulation.lost', $borrowedLoan));
    $this->get(route('manage.circulation.index', ['code' => 'BK-88888-02']))->assertOk()->assertDontSee(route('manage.circulation.lost', $reservedLoan));
});

test('a lost loan shows up in the fines list with its lost amount', function () {
    $loan = Loan::factory()->active()->handedOver()->forItem(circulationItem())->create();
    $this->post(route('manage.circulation.lost', $loan));

    $this->get(route('manage.fines.index'))
        ->assertOk()
        ->assertSee(BookBatch::formatRupiah((int) config('library.fine.lost')));
});
