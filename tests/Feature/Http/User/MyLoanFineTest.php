<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Testing\TestResponse;

function memberFineLoan(User $user, array $attributes = []): Loan
{
    $item = BookItem::factory()->for(Book::factory())->create();

    return Loan::factory()->returned()->forItem($item)->for($user)->create($attributes + [
        'fine_late' => 3000,
        'fine_damage' => 5000,
    ]);
}

function memberLoansJson($test): TestResponse
{
    return $test->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->getJson(route('my-loans.index'));
}

test('a member with an unpaid fine sees the warning with the total', function () {
    $member = User::factory()->create();
    memberFineLoan($member);
    memberFineLoan($member, ['fine_late' => 2000, 'fine_damage' => 0]);

    $this->actingAs($member)->get(route('my-loans.index'))
        ->assertOk()
        ->assertSee(__('Anda punya denda yang belum lunas: :amount', ['amount' => 'Rp 10.000']));
});

test('no warning shows when every fine is paid or the member has none', function () {
    $member = User::factory()->create();
    memberFineLoan($member, ['fine_paid_at' => now()]);

    $this->actingAs($member)->get(route('my-loans.index'))
        ->assertOk()
        ->assertDontSee(__('Bayar denda ke petugas perpustakaan. Rincian ada di kolom Denda pada tabel di bawah.'));

    $this->actingAs(User::factory()->create())->get(route('my-loans.index'))
        ->assertOk()
        ->assertDontSee(__('Bayar denda ke petugas perpustakaan. Rincian ada di kolom Denda pada tabel di bawah.'));
});

test('fines of other members never count toward the warning', function () {
    memberFineLoan(User::factory()->create());

    $this->actingAs(User::factory()->create())->get(route('my-loans.index'))
        ->assertOk()
        ->assertDontSee(__('Bayar denda ke petugas perpustakaan. Rincian ada di kolom Denda pada tabel di bawah.'));
});

test('the loans table shows the fine breakdown and its payment status', function () {
    $member = User::factory()->create();
    memberFineLoan($member);
    memberFineLoan($member, ['fine_paid_at' => now()]);

    $this->actingAs($member);

    memberLoansJson($this)
        ->assertOk()
        ->assertSee('Rp 8.000', false)
        ->assertSee(__('Belum lunas'), false)
        ->assertSee(__('Lunas'), false);
});
