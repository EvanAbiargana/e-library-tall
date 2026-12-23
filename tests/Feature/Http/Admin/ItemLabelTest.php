<?php

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\User;
use App\Support\BarcodeImage;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());
});

test('barcode image is an svg data uri', function () {
    $prefix = 'data:image/svg+xml;base64,';
    $uri = BarcodeImage::dataUri('BK-00001-01');

    expect($uri)->toStartWith($prefix)
        ->and(base64_decode(substr($uri, strlen($prefix))))->toContain('<svg');
});

test('qr image is an svg data uri', function () {
    $prefix = 'data:image/svg+xml;base64,';
    $uri = BarcodeImage::qrDataUri('BK-00001-01');

    expect($uri)->toStartWith($prefix)
        ->and(base64_decode(substr($uri, strlen($prefix))))->toContain('<svg');
});

test('prints the label of one item', function () {
    $item = BookItem::factory()->create(['code' => 'BK-00001-01']);

    $this->get(route('admin.items.label', $item))
        ->assertOk()
        ->assertSee('BK-00001-01')
        ->assertSee($item->book->title)
        ->assertSee('data:image/svg+xml;base64,', false);

    $this->assertDatabaseHas('activity_logs', ['activity' => 'print_label']);
});

test('prints one label for every item of a book', function () {
    $book = Book::factory()->create();
    $book->addItems(3);

    $response = $this->get(route('admin.books.labels', $book))->assertOk();

    expect(substr_count($response->getContent(), 'class="label"'))->toBe(3);
});

test('prints one label for every item of a batch', function () {
    $batch = BookBatch::factory()->create();
    BookItem::factory()->count(2)->create(['batch_id' => $batch->id]);
    BookItem::factory()->create();

    $response = $this->get(route('admin.batches.labels', $batch))->assertOk();

    expect(substr_count($response->getContent(), 'class="label"'))->toBe(2);
});

test('a book without items shows an error instead of an empty sheet', function () {
    $book = Book::factory()->create();

    $this->get(route('admin.books.labels', $book))->assertSessionHas('error');
});

test('only admin can print labels', function () {
    $item = BookItem::factory()->create();

    $this->actingAs(User::factory()->petugas()->create())
        ->get(route('admin.items.label', $item))
        ->assertForbidden();

    auth()->logout();
    $this->get(route('admin.items.label', $item))->assertRedirect(route('login'));
});
