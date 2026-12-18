<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // Mocking: disk palsu supaya test tidak menulis file sungguhan
    Storage::fake('public');
    Storage::fake('local');

    $this->actingAs(User::factory()->admin()->create());
});

function validBookData(array $overrides = []): array
{
    return array_merge([
        'category_id' => Category::factory()->create()->id,
        'title' => 'Belajar Laravel',
        'author' => 'Evan',
        'publisher' => 'Penerbit Contoh',
        'year' => 2024,
        'description' => 'Panduan singkat.',
        'cover' => UploadedFile::fake()->image('cover.jpg'),
        'file' => UploadedFile::fake()->create('buku.pdf', 500, 'application/pdf'),
    ], $overrides);
}

test('admin can open the create and edit book pages', function () {
    $book = Book::factory()->create();

    $this->get(route('admin.books.create'))->assertOk();
    $this->get(route('admin.books.edit', $book))->assertOk();
});

test('admin can add a book with cover and pdf file', function () {
    $this->post(route('admin.books.store'), validBookData())
        ->assertRedirect(route('admin.books.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('books', ['title' => 'Belajar Laravel', 'file_type' => 'pdf']);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'create_book']);

    $book = Book::where('title', 'Belajar Laravel')->firstOrFail();
    expect(Storage::disk('public')->exists($book->cover))->toBeTrue();
    expect(Storage::disk('local')->exists($book->file_path))->toBeTrue();
});

test('book form rejects missing or invalid input', function (array $override, string $field) {
    $this->post(route('admin.books.store'), validBookData($override))
        ->assertSessionHasErrors($field);

    $this->assertDatabaseCount('books', 0);
})->with([
    'no title' => [['title' => ''], 'title'],
    'no author' => [['author' => ''], 'author'],
    'unknown category' => [['category_id' => 9999], 'category_id'],
    'year in the future' => [['year' => 2999], 'year'],
    'cover is not an image' => [['cover' => 'bukan-file'], 'cover'],
    'file is not pdf/epub' => [['file' => 'bukan-file'], 'file'],
]);

test('uploaded files must have the right type and size', function () {
    $this->post(route('admin.books.store'), validBookData(['file' => UploadedFile::fake()->create('virus.exe', 10)]))
        ->assertSessionHasErrors('file');

    $this->post(route('admin.books.store'), validBookData(['file' => UploadedFile::fake()->create('big.pdf', 30000, 'application/pdf')]))
        ->assertSessionHasErrors('file');

    $this->post(route('admin.books.store'), validBookData(['cover' => UploadedFile::fake()->create('cover.pdf', 10)]))
        ->assertSessionHasErrors('cover');

    $this->assertDatabaseCount('books', 0);
});

test('cover and file are required when adding a book', function () {
    $data = validBookData();
    unset($data['cover'], $data['file']);

    $this->post(route('admin.books.store'), $data)
        ->assertSessionHasErrors(['cover', 'file']);
});

test('admin can update book data without uploading new files', function () {
    $book = Book::factory()->create(['title' => 'Judul Lama']);

    $this->put(route('admin.books.update', $book), [
        'category_id' => $book->category_id,
        'title' => 'Judul Baru',
        'author' => $book->author,
    ])->assertRedirect(route('admin.books.index'));

    $this->assertDatabaseHas('books', ['id' => $book->id, 'title' => 'Judul Baru']);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'update_book']);
});

test('replacing the cover removes the old cover file', function () {
    Storage::disk('public')->put('covers/old.jpg', 'x');
    $book = Book::factory()->create(['cover' => 'covers/old.jpg']);

    $this->put(route('admin.books.update', $book), [
        'category_id' => $book->category_id,
        'title' => $book->title,
        'author' => $book->author,
        'cover' => UploadedFile::fake()->image('new.jpg'),
    ])->assertRedirect(route('admin.books.index'));

    expect(Storage::disk('public')->exists('covers/old.jpg'))->toBeFalse();
    expect(Storage::disk('public')->exists($book->refresh()->cover))->toBeTrue();
});

test('deleting a book keeps its files so it can be restored', function () {
    Storage::disk('public')->put('covers/x.jpg', 'x');
    Storage::disk('local')->put('books/x.pdf', 'x');
    $book = Book::factory()->create(['cover' => 'covers/x.jpg', 'file_path' => 'books/x.pdf']);

    $this->delete(route('admin.books.destroy', $book))
        ->assertSessionHas('success');

    $this->assertSoftDeleted('books', ['id' => $book->id]);
    expect(Storage::disk('public')->exists('covers/x.jpg'))->toBeTrue();
    expect(Storage::disk('local')->exists('books/x.pdf'))->toBeTrue();
    $this->assertDatabaseHas('activity_logs', ['activity' => 'delete_book']);
});

test('a book with pending or active loans cannot be deleted', function (string $state) {
    $book = Book::factory()->create();
    $factory = Loan::factory()->for($book);

    if ($state === 'active') {
        $factory = $factory->active();
    }

    $factory->create();

    $this->delete(route('admin.books.destroy', $book))
        ->assertSessionHas('error');

    $this->assertDatabaseHas('books', ['id' => $book->id]);
})->with(['pending', 'active']);

test('admin can open the detail panel of a book with its items and loans', function () {
    $book = Book::factory()->create(['title' => 'Buku Detail']);
    $item = $book->addItems(2)->first();
    $borrower = User::factory()->create(['name' => 'Peminjam Contoh']);
    Loan::factory()->create(['book_id' => $book->id, 'user_id' => $borrower->id, 'book_item_id' => $item->id]);

    $this->get(route('admin.books.detail', $book))
        ->assertOk()
        ->assertSee('Buku Detail')
        ->assertSee($item->code)
        ->assertSee('Peminjam Contoh');
});

test('admin can open the detail panel of a deleted book', function () {
    $book = Book::factory()->create();
    $book->delete();

    $this->get(route('admin.books.detail', $book))->assertOk();
});

test('non-admin cannot open the book detail panel', function () {
    $book = Book::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.books.detail', $book))->assertForbidden();
});
