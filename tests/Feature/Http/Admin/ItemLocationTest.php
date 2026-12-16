<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());
});

test('admin can set the location of an item and it is recorded in the history', function () {
    $item = BookItem::factory()->create();

    $this->patch(route('admin.items.update', $item), [
        'status' => 'tersedia', 'condition' => 'baru', 'location' => 'Rak A2, baris 3',
    ])->assertSessionHas('success');

    expect($item->refresh()->location)->toBe('Rak A2, baris 3');

    $this->assertDatabaseHas('book_item_logs', [
        'book_item_id' => $item->id,
        'event' => 'updated',
        'from_location' => null,
        'to_location' => 'Rak A2, baris 3',
    ]);
});

test('a form without a location field leaves the location alone', function () {
    $item = BookItem::factory()->create(['location' => 'Rak B1']);

    $this->patch(route('admin.items.update', $item), ['status' => 'tersedia', 'condition' => 'baik']);

    expect($item->refresh()->location)->toBe('Rak B1');
});

test('an empty location clears it and the history keeps the old one', function () {
    $item = BookItem::factory()->create(['location' => 'Rak B1']);

    $this->patch(route('admin.items.update', $item), ['status' => 'tersedia', 'condition' => 'baru', 'location' => '']);

    expect($item->refresh()->location)->toBeNull();

    $this->assertDatabaseHas('book_item_logs', [
        'book_item_id' => $item->id,
        'from_location' => 'Rak B1',
        'to_location' => null,
    ]);
});

test('the location is limited to 100 characters', function () {
    $item = BookItem::factory()->create();

    $this->patch(route('admin.items.update', $item), [
        'status' => 'tersedia', 'condition' => 'baru', 'location' => str_repeat('a', 101),
    ])->assertSessionHasErrors('location');
});

test('items added with a location start there', function () {
    $book = Book::factory()->create();

    $this->post(route('admin.books.items.store', $book), ['count' => 2, 'location' => 'Rak C3'])
        ->assertSessionHas('success');

    expect($book->items()->where('location', 'Rak C3')->count())->toBe(2);

    $this->assertDatabaseHas('book_item_logs', ['event' => 'created', 'to_location' => 'Rak C3']);
});

test('the label and the history page show the location', function () {
    $item = BookItem::factory()->create(['code' => 'BK-99999-01', 'location' => 'Rak D4']);

    $this->get(route('admin.items.label', $item))->assertOk()->assertSee('Rak D4');
    $this->get(route('admin.items.show', $item))->assertOk()->assertSee('Rak D4');
});
