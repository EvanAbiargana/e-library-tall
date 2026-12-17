<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');

    $this->actingAs(User::factory()->admin()->create());
});

function bookPayload(array $overrides = []): array
{
    return array_merge([
        'category_id' => Category::factory()->create()->id,
        'title' => 'Belajar Laravel',
        'author' => 'Evan',
        'cover' => UploadedFile::fake()->image('cover.jpg'),
        'file' => UploadedFile::fake()->create('buku.pdf', 500, 'application/pdf'),
    ], $overrides);
}

test('creating a book creates the requested number of items', function () {
    $this->post(route('admin.books.store'), bookPayload(['copies' => 3]))
        ->assertRedirect(route('admin.books.index'));

    $book = Book::firstWhere('title', 'Belajar Laravel');

    expect($book->items()->orderBy('code')->pluck('code')->all())->toBe([
        sprintf('BK-%05d-01', $book->id),
        sprintf('BK-%05d-02', $book->id),
        sprintf('BK-%05d-03', $book->id),
    ]);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'create_book']);
});

test('a book gets one item when the number of copies is left out', function () {
    $this->post(route('admin.books.store'), bookPayload());

    expect(Book::firstWhere('title', 'Belajar Laravel')->items()->count())->toBe(1);
});

test('number of copies must be between 1 and 50', function (mixed $copies) {
    $this->post(route('admin.books.store'), bookPayload(['copies' => $copies]))
        ->assertSessionHasErrors('copies');

    $this->assertDatabaseCount('books', 0);
    $this->assertDatabaseCount('book_items', 0);
})->with([0, 51, 'banyak']);

test('the create form shows the copies field and the edit form does not', function () {
    $book = Book::factory()->create();

    $this->get(route('admin.books.create'))->assertOk()->assertSee('name="copies"', false);
    $this->get(route('admin.books.edit', $book))->assertOk()->assertDontSee('name="copies"', false);
});

test('the edit page lists the items of the book', function () {
    $book = Book::factory()->create();
    $book->addItems(2);

    $this->get(route('admin.books.edit', $book))
        ->assertOk()
        ->assertSee(sprintf('BK-%05d-01', $book->id))
        ->assertSee(sprintf('BK-%05d-02', $book->id));
});

test('the edit page shows who is borrowing an item', function () {
    $book = Book::factory()->create();
    $item = $book->addItems(1)->first();
    $member = User::factory()->create(['name' => 'Peminjam Contoh']);
    Loan::factory()->active()->for($member)->create(['book_id' => $book->id, 'book_item_id' => $item->id]);

    $this->get(route('admin.books.edit', $book))->assertSee('Peminjam Contoh');
});

test('admin can add items to an existing book', function () {
    $book = Book::factory()->create();
    $book->addItems(2);

    $this->post(route('admin.books.items.store', $book), ['count' => 2])
        ->assertSessionHas('success');

    expect($book->items()->count())->toBe(4);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'create_item']);
});

test('the number of items to add is validated', function (mixed $count) {
    $book = Book::factory()->create();

    $this->post(route('admin.books.items.store', $book), ['count' => $count])
        ->assertSessionHasErrors('count');

    expect($book->items()->count())->toBe(0);
})->with([0, 51, 'x', null]);

test('admin can change the status, condition and notes of an item', function () {
    $item = BookItem::factory()->create();

    $this->patch(route('admin.items.update', $item), ['status' => 'rusak', 'condition' => 'rusak_berat', 'notes' => 'Halaman 10 hilang'])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('book_items', ['id' => $item->id, 'status' => 'rusak', 'condition' => 'rusak_berat', 'notes' => 'Halaman 10 hilang']);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'update_item']);
});

test('item status must be a known value', function () {
    $item = BookItem::factory()->create();

    $this->patch(route('admin.items.update', $item), ['status' => 'dipinjam', 'condition' => 'baik'])
        ->assertSessionHasErrors('status');

    expect($item->refresh()->status)->toBe('tersedia');
});

test('item condition must be a known value', function (mixed $condition) {
    $item = BookItem::factory()->create();

    $this->patch(route('admin.items.update', $item), ['status' => 'tersedia', 'condition' => $condition])
        ->assertSessionHasErrors('condition');

    expect($item->refresh()->condition)->toBe('baru');
})->with(['bagus', '', null]);

test('the edit page shows the condition of each item', function () {
    $book = Book::factory()->create();
    BookItem::factory()->for($book)->create(['condition' => 'rusak_ringan']);

    $this->get(route('admin.books.edit', $book))
        ->assertOk()
        ->assertSee('name="condition"', false)
        ->assertSee(BookItem::conditionLabel('rusak_ringan'));
});

test('admin can delete an item that is not borrowed', function () {
    $item = BookItem::factory()->create();

    $this->delete(route('admin.items.destroy', $item))->assertSessionHas('success');

    $this->assertSoftDeleted('book_items', ['id' => $item->id]);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'delete_item']);
});

test('an item that is currently borrowed cannot be deleted', function () {
    $item = BookItem::factory()->create();
    Loan::factory()->active()->create(['book_id' => $item->book_id, 'book_item_id' => $item->id]);

    $this->delete(route('admin.items.destroy', $item))->assertSessionHas('error');

    $this->assertDatabaseHas('book_items', ['id' => $item->id]);
});

test('only admin can manage items', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));
    $book = Book::factory()->create();
    $item = BookItem::factory()->create();

    $this->post(route('admin.books.items.store', $book), ['count' => 1])->assertForbidden();
    $this->patch(route('admin.items.update', $item), ['status' => 'rusak', 'condition' => 'baik'])->assertForbidden();
    $this->delete(route('admin.items.destroy', $item))->assertForbidden();

    $this->assertDatabaseHas('book_items', ['id' => $item->id, 'status' => 'tersedia']);
})->with(['petugas', 'user']);

test('a copy that is on loan cannot be changed to lost or damaged from the item form', function (string $stage) {
    $item = BookItem::factory()->for(Book::factory()->create())->create();
    $loan = Loan::factory()->active()->forItem($item);
    $stage === 'borrowed' ? $loan->handedOver()->create() : $loan->create();

    foreach (['hilang', 'rusak'] as $status) {
        $this->patch(route('admin.items.update', $item), ['status' => $status, 'condition' => $item->condition])
            ->assertSessionHas('error');
    }

    expect($item->refresh()->status)->toBe('tersedia');
})->with(['reserved', 'borrowed']);

test('a copy on loan can still have its condition or notes edited without changing the status', function () {
    $item = BookItem::factory()->for(Book::factory()->create())->create(['condition' => 'baik']);
    Loan::factory()->active()->handedOver()->forItem($item)->create();

    $this->patch(route('admin.items.update', $item), ['status' => 'tersedia', 'condition' => 'rusak_ringan', 'notes' => 'halaman sobek'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    expect($item->refresh()->condition)->toBe('rusak_ringan');
});

test('a copy without a running loan can be marked lost from the item form', function () {
    $item = BookItem::factory()->for(Book::factory()->create())->create();
    Loan::factory()->active()->handedOver()->returned()->forItem($item)->create();

    $this->patch(route('admin.items.update', $item), ['status' => 'hilang', 'condition' => $item->condition])
        ->assertSessionHas('success');

    expect($item->refresh()->status)->toBe('hilang');
});

test('an overdue copy that was not returned cannot be deleted', function () {
    $item = BookItem::factory()->for(Book::factory()->create())->create();
    Loan::factory()->overdue()->handedOver(now()->subDays(10))->forItem($item)->create();

    $this->delete(route('admin.items.destroy', $item))->assertSessionHas('error');

    expect($item->refresh()->trashed())->toBeFalse();
});
