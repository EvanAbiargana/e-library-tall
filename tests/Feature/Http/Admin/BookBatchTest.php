<?php

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');

    $this->actingAs(User::factory()->admin()->create());
});

test('admin can open the batch page', function () {
    BookBatch::factory()->create(['code' => 'BATCH-001']);

    $this->get(route('admin.batches.index'))->assertOk()->assertSee('BATCH-001');
});

test('admin can create a batch and the code counts up', function () {
    $this->post(route('admin.batches.store'), ['purchased_at' => today()->toDateString(), 'notes' => 'Toko Buku A'])
        ->assertSessionHas('success');
    $this->post(route('admin.batches.store'), ['purchased_at' => today()->toDateString()])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('book_batches', ['code' => 'BATCH-001', 'notes' => 'Toko Buku A']);
    $this->assertDatabaseHas('book_batches', ['code' => 'BATCH-002']);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'create_batch']);
});

test('the purchase date is required and must be a date', function (mixed $date) {
    $this->post(route('admin.batches.store'), ['purchased_at' => $date])
        ->assertSessionHasErrors('purchased_at');

    $this->assertDatabaseCount('book_batches', 0);
})->with([null, 'bukan tanggal']);

test('the purchase date cannot be in the future', function () {
    $this->post(route('admin.batches.store'), ['purchased_at' => today()->addDay()->toDateString()])
        ->assertSessionHasErrors('purchased_at');

    $this->assertDatabaseCount('book_batches', 0);
});

test('the batch page counts copies per condition', function () {
    $batch = BookBatch::factory()->create();
    BookItem::factory()->count(2)->create(['batch_id' => $batch->id, 'condition' => 'baru']);
    BookItem::factory()->create(['batch_id' => $batch->id, 'condition' => 'rusak_berat']);

    $listed = $this->get(route('admin.batches.index'))->assertOk()->viewData('batches')->first();

    expect((int) $listed->items_count)->toBe(3)
        ->and((int) $listed->getAttribute('baru_count'))->toBe(2)
        ->and((int) $listed->getAttribute('rusak_berat_count'))->toBe(1)
        ->and((int) $listed->getAttribute('baik_count'))->toBe(0);
});

test('an empty batch can be deleted', function () {
    $batch = BookBatch::factory()->create();

    $this->delete(route('admin.batches.destroy', $batch))->assertSessionHas('success');

    $this->assertDatabaseMissing('book_batches', ['id' => $batch->id]);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'delete_batch']);
});

test('a batch that still has copies cannot be deleted', function () {
    $item = BookItem::factory()->create(['batch_id' => BookBatch::factory()->create()->id]);

    $this->delete(route('admin.batches.destroy', $item->batch))->assertSessionHas('error');

    $this->assertDatabaseHas('book_batches', ['id' => $item->batch_id]);
});

test('admin can add items to a book under a batch', function () {
    $book = Book::factory()->create();
    $batch = BookBatch::factory()->create();

    $this->post(route('admin.books.items.store', $book), ['count' => 3, 'batch_id' => $batch->id])
        ->assertSessionHas('success');

    expect($book->items()->count())->toBe(3)
        ->and($batch->items()->count())->toBe(3);
});

test('items can still be added without a batch', function () {
    $book = Book::factory()->create();

    $this->post(route('admin.books.items.store', $book), ['count' => 1, 'batch_id' => null])
        ->assertSessionHas('success');

    expect($book->items()->whereNull('batch_id')->count())->toBe(1);
});

test('an unknown batch is rejected when adding items', function () {
    $book = Book::factory()->create();

    $this->post(route('admin.books.items.store', $book), ['count' => 1, 'batch_id' => 999])
        ->assertSessionHasErrors('batch_id');

    expect($book->items()->count())->toBe(0);
});

test('creating a book can put its copies in a batch', function () {
    $batch = BookBatch::factory()->create();

    $this->post(route('admin.books.store'), [
        'category_id' => Category::factory()->create()->id,
        'title' => 'Belajar Batch',
        'author' => 'Evan',
        'cover' => UploadedFile::fake()->image('cover.jpg'),
        'file' => UploadedFile::fake()->create('buku.pdf', 500, 'application/pdf'),
        'copies' => 2,
        'batch_id' => $batch->id,
    ])->assertRedirect(route('admin.books.index'));

    $book = Book::firstWhere('title', 'Belajar Batch');

    expect($book->items()->where('batch_id', $batch->id)->count())->toBe(2);
});

test('admin can move an item to a batch and take it out again', function () {
    $batch = BookBatch::factory()->create();
    $item = BookItem::factory()->create();

    $this->patch(route('admin.items.update', $item), ['status' => 'tersedia', 'condition' => 'baik', 'batch_id' => $batch->id])
        ->assertSessionHas('success');
    expect($item->refresh()->batch_id)->toBe($batch->id);

    $this->patch(route('admin.items.update', $item), ['status' => 'tersedia', 'condition' => 'baik', 'batch_id' => ''])
        ->assertSessionHas('success');
    expect($item->refresh()->batch_id)->toBeNull();
});

test('the create and edit pages list the batches to choose from', function () {
    BookBatch::factory()->create(['code' => 'BATCH-007']);
    $book = Book::factory()->create();

    $this->get(route('admin.books.create'))->assertOk()->assertSee('BATCH-007');
    $this->get(route('admin.books.edit', $book))->assertOk()->assertSee('BATCH-007');
});

test('only admin can manage batches', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));
    $batch = BookBatch::factory()->create();

    $this->get(route('admin.batches.index'))->assertForbidden();
    $this->post(route('admin.batches.store'), ['purchased_at' => today()->toDateString()])->assertForbidden();
    $this->delete(route('admin.batches.destroy', $batch))->assertForbidden();

    $this->assertDatabaseCount('book_batches', 1);
})->with(['petugas', 'user']);

test('a batch can be created with a supplier and a price per copy', function () {
    $this->post(route('admin.batches.store'), [
        'purchased_at' => today()->toDateString(),
        'supplier' => 'Toko Buku Gramedia',
        'unit_price' => '75000',
    ])->assertSessionHas('success');

    $this->assertDatabaseHas('book_batches', ['supplier' => 'Toko Buku Gramedia', 'unit_price' => 75000]);
});

test('supplier and price are optional', function () {
    $this->post(route('admin.batches.store'), ['purchased_at' => today()->toDateString(), 'supplier' => '', 'unit_price' => ''])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('book_batches', ['code' => 'BATCH-001', 'supplier' => null, 'unit_price' => null]);
});

test('the price must be a whole number that is not negative', function (mixed $price) {
    $this->post(route('admin.batches.store'), ['purchased_at' => today()->toDateString(), 'unit_price' => $price])
        ->assertSessionHasErrors('unit_price');

    $this->assertDatabaseCount('book_batches', 0);
})->with([-1, 'murah', '1500.5']);

test('the batch page shows the supplier, the price, and the total cost', function () {
    $batch = BookBatch::factory()->create(['supplier' => 'CV Buku Maju', 'unit_price' => 50000]);
    BookItem::factory()->count(3)->create(['batch_id' => $batch->id]);

    $this->get(route('admin.batches.index'))
        ->assertOk()
        ->assertSee('CV Buku Maju')
        ->assertSee('Rp 50.000')
        ->assertSee('Rp 150.000');
});

test('the total cost is empty while the price is unknown', function () {
    $batch = BookBatch::factory()->create(['unit_price' => null]);
    BookItem::factory()->create(['batch_id' => $batch->id]);

    expect($batch->totalPrice())->toBeNull()
        ->and(BookBatch::formatRupiah(null))->toBe('—');
});

test('the total cost only counts copies that are not deleted', function () {
    $batch = BookBatch::factory()->create(['unit_price' => 10000]);
    BookItem::factory()->count(2)->create(['batch_id' => $batch->id]);
    BookItem::factory()->create(['batch_id' => $batch->id])->delete();

    expect($batch->totalPrice())->toBe(20000);
});

test('admin can open the edit page of a batch', function () {
    $batch = BookBatch::factory()->create(['code' => 'BATCH-042', 'supplier' => 'Toko A']);
    $item = BookItem::factory()->create(['batch_id' => $batch->id]);

    $this->get(route('admin.batches.edit', $batch))
        ->assertOk()
        ->assertSee('BATCH-042')
        ->assertSee('Toko A')
        ->assertSee($item->book->title);
});

test('admin can edit the date, supplier, price, and notes of a batch', function () {
    $batch = BookBatch::factory()->create(['code' => 'BATCH-001', 'supplier' => 'Lama', 'unit_price' => 1000]);

    $this->put(route('admin.batches.update', $batch), [
        'purchased_at' => '2026-01-15',
        'supplier' => 'Supplier Baru',
        'unit_price' => '85000',
        'notes' => 'Pembelian ulang',
    ])->assertRedirect(route('admin.batches.edit', $batch))->assertSessionHas('success');

    $batch->refresh();

    expect($batch->supplier)->toBe('Supplier Baru')
        ->and($batch->unit_price)->toBe(85000)
        ->and($batch->purchased_at->toDateString())->toBe('2026-01-15')
        ->and($batch->notes)->toBe('Pembelian ulang')
        ->and($batch->code)->toBe('BATCH-001');
    $this->assertDatabaseHas('activity_logs', ['activity' => 'update_batch']);
});

test('editing a batch validates its fields', function () {
    $batch = BookBatch::factory()->create();

    $this->put(route('admin.batches.update', $batch), ['purchased_at' => today()->addDay()->toDateString(), 'supplier' => str_repeat('x', 151)])
        ->assertSessionHasErrors(['purchased_at', 'supplier']);
});

test('admin can add copies of a book straight into a batch', function () {
    $batch = BookBatch::factory()->create();
    $book = Book::factory()->create();

    $this->post(route('admin.batches.items.store', $batch), ['book_id' => $book->id, 'count' => 4, 'location' => 'Rak A2'])
        ->assertSessionHas('success');

    expect($batch->items()->count())->toBe(4)
        ->and($book->items()->where('location', 'Rak A2')->count())->toBe(4);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'create_item', 'book_id' => $book->id]);
});

test('copies cannot be added to a batch for a digital book or a deleted book', function () {
    $batch = BookBatch::factory()->create();
    $digital = Book::factory()->create(['type' => 'digital']);
    $deleted = Book::factory()->create();
    $deleted->delete();

    $this->post(route('admin.batches.items.store', $batch), ['book_id' => $digital->id, 'count' => 1])
        ->assertSessionHas('error');
    $this->post(route('admin.batches.items.store', $batch), ['book_id' => $deleted->id, 'count' => 1])
        ->assertSessionHasErrors('book_id');

    expect($batch->items()->count())->toBe(0);
});

test('the number of copies added to a batch must be between 1 and 50', function (mixed $count) {
    $batch = BookBatch::factory()->create();

    $this->post(route('admin.batches.items.store', $batch), ['book_id' => Book::factory()->create()->id, 'count' => $count])
        ->assertSessionHasErrors('count');
})->with([0, 51, 'banyak']);

test('only admin can edit a batch or add copies to it', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));
    $batch = BookBatch::factory()->create(['supplier' => 'Asli']);
    $book = Book::factory()->create();

    $this->get(route('admin.batches.edit', $batch))->assertForbidden();
    $this->put(route('admin.batches.update', $batch), ['purchased_at' => today()->toDateString(), 'supplier' => 'Diubah'])->assertForbidden();
    $this->post(route('admin.batches.items.store', $batch), ['book_id' => $book->id, 'count' => 1])->assertForbidden();

    expect($batch->refresh()->supplier)->toBe('Asli')
        ->and($batch->items()->count())->toBe(0);
})->with(['petugas', 'user']);
