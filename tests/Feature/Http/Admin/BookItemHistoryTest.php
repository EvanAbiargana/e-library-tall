<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

test('a new item starts its history with the first condition', function () {
    $item = Book::factory()->create()->addItems(1)->first();

    $this->assertDatabaseHas('book_item_logs', [
        'book_item_id' => $item->id,
        'user_id' => $this->admin->id,
        'event' => 'created',
        'to_condition' => 'baru',
        'to_status' => 'tersedia',
    ]);
});

test('a change of condition records who did it and what it was before', function () {
    $item = BookItem::factory()->create();

    $item->applyChanges(['condition' => 'rusak_ringan']);

    $this->assertDatabaseHas('book_item_logs', [
        'book_item_id' => $item->id,
        'user_id' => $this->admin->id,
        'event' => 'updated',
        'from_condition' => 'baru',
        'to_condition' => 'rusak_ringan',
    ]);
});

test('nothing is recorded when status and condition stay the same', function () {
    $item = BookItem::factory()->create();

    $item->applyChanges(['notes' => 'Hanya catatan']);

    expect($item->logs()->where('event', 'updated')->count())->toBe(0);
});

test('changing an item from the admin form is recorded', function () {
    $item = BookItem::factory()->create();

    $this->patch(route('admin.items.update', $item), ['status' => 'rusak', 'condition' => 'rusak_berat'])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('book_item_logs', [
        'book_item_id' => $item->id,
        'event' => 'updated',
        'to_status' => 'rusak',
        'to_condition' => 'rusak_berat',
    ]);
});

test('returning a copy records the loan and the condition it came back in', function () {
    $petugas = User::factory()->petugas()->create();
    $this->actingAs($petugas);
    $item = BookItem::factory()->create();
    $loan = Loan::factory()->active()->handedOver()->forItem($item)->create();

    $this->post(route('manage.circulation.return', $loan), ['condition' => 'rusak_berat'])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('book_item_logs', [
        'book_item_id' => $item->id,
        'loan_id' => $loan->id,
        'user_id' => $petugas->id,
        'event' => 'returned',
        'from_condition' => 'baru',
        'to_condition' => 'rusak_berat',
        'from_status' => 'tersedia',
        'to_status' => 'rusak',
    ]);
});

test('the history page shows the changes and the loans of the item', function () {
    $item = BookItem::factory()->create(['code' => 'BK-88888-01']);
    $member = User::factory()->create(['name' => 'Peminjam Riwayat']);
    Loan::factory()->for($member)->forItem($item)->active()->handedOver()->create();
    $item->applyChanges(['condition' => 'baik']);

    $this->get(route('admin.items.show', $item))
        ->assertOk()
        ->assertSee('BK-88888-01')
        ->assertSee('Peminjam Riwayat')
        ->assertSee(BookItem::conditionLabel('baik'));
});

test('only admin can open the item history', function () {
    $item = BookItem::factory()->create();

    $this->actingAs(User::factory()->petugas()->create())
        ->get(route('admin.items.show', $item))
        ->assertForbidden();
});
