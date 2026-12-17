<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;

function fineLoan(array $attributes = [], array $user = []): Loan
{
    $item = BookItem::factory()->for(Book::factory())->create();

    return Loan::factory()->returned()->forItem($item)->for(User::factory()->create($user))->create($attributes + [
        'fine_late' => 3000,
        'fine_damage' => 5000,
    ]);
}

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create();
    $this->actingAs($this->petugas);
});

test('only staff can open the fines page', function () {
    $this->actingAs(User::factory()->create())->get(route('manage.fines.index'))->assertForbidden();
});

test('the fines page lists unpaid fines with the totals by default', function () {
    fineLoan([], ['name' => 'Budi Belum Bayar']);
    fineLoan(['fine_paid_at' => now()], ['name' => 'Sari Sudah Bayar']);

    $this->get(route('manage.fines.index'))
        ->assertOk()
        ->assertSee('Budi Belum Bayar')
        ->assertDontSee('Sari Sudah Bayar')
        ->assertSee('Rp 8.000');
});

test('the status filter can show paid fines or all of them', function () {
    fineLoan([], ['name' => 'Budi Belum Bayar']);
    fineLoan(['fine_paid_at' => now()], ['name' => 'Sari Sudah Bayar']);

    $this->get(route('manage.fines.index', ['status' => 'paid']))
        ->assertSee('Sari Sudah Bayar')->assertDontSee('Budi Belum Bayar');

    $this->get(route('manage.fines.index', ['status' => 'all']))
        ->assertSee('Sari Sudah Bayar')->assertSee('Budi Belum Bayar');
});

test('loans without a fine are not listed', function () {
    fineLoan(['fine_late' => 0, 'fine_damage' => 0], ['name' => 'Tanpa Denda']);

    $this->get(route('manage.fines.index', ['status' => 'all']))->assertDontSee('Tanpa Denda');
});

test('the member filter searches by name or email', function () {
    fineLoan([], ['name' => 'Budi Cari']);
    fineLoan([], ['name' => 'Orang Lain']);

    $this->get(route('manage.fines.index', ['q' => 'Budi']))
        ->assertSee('Budi Cari')->assertDontSee('Orang Lain');
});

test('staff can mark a fine as paid and it is logged', function () {
    $loan = fineLoan();

    $this->post(route('manage.fines.pay', $loan))
        ->assertRedirect()
        ->assertSessionHas('success');

    $loan->refresh();

    expect($loan->fine_paid_at)->not->toBeNull()
        ->and($loan->fine_paid_by)->toBe($this->petugas->id)
        ->and($loan->hasUnpaidFine())->toBeFalse();
    $this->assertDatabaseHas('activity_logs', ['activity' => 'pay_fine']);
});

test('a fine already paid or a loan without a fine cannot be paid again', function () {
    $paid = fineLoan(['fine_paid_at' => now()->subDay()]);
    $none = fineLoan(['fine_late' => 0, 'fine_damage' => 0]);

    $this->post(route('manage.fines.pay', $paid))->assertSessionHas('error');
    $this->post(route('manage.fines.pay', $none))->assertSessionHas('error');

    expect($none->refresh()->fine_paid_at)->toBeNull();
});

test('members cannot mark fines as paid', function () {
    $loan = fineLoan();

    $this->actingAs(User::factory()->create())->post(route('manage.fines.pay', $loan))->assertForbidden();

    expect($loan->refresh()->fine_paid_at)->toBeNull();
});
