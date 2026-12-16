<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function typedBookPayload(array $overrides = []): array
{
    return array_merge([
        'category_id' => Category::factory()->create()->id,
        'title' => 'Buku Berjenis',
        'author' => 'Evan',
        'cover' => UploadedFile::fake()->image('cover.jpg'),
        'file' => UploadedFile::fake()->create('buku.pdf', 500, 'application/pdf'),
    ], $overrides);
}

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');

    $this->actingAs(User::factory()->admin()->create());
});

test('a physical-only book needs no file and gets its copies', function () {
    $this->post(route('admin.books.store'), typedBookPayload(['type' => 'fisik', 'file' => null, 'copies' => 2]))
        ->assertRedirect(route('admin.books.index'));

    $book = Book::firstWhere('title', 'Buku Berjenis');

    expect($book->type)->toBe('fisik')
        ->and($book->file_path)->toBeNull()
        ->and($book->file_type)->toBeNull()
        ->and($book->items()->count())->toBe(2);
});

test('a physical-only book rejects an uploaded file', function () {
    $this->post(route('admin.books.store'), typedBookPayload(['type' => 'fisik']))
        ->assertSessionHasErrors('file');

    $this->assertDatabaseCount('books', 0);
});

test('a digital book needs a file', function () {
    $this->post(route('admin.books.store'), typedBookPayload(['type' => 'digital', 'file' => null]))
        ->assertSessionHasErrors('file');

    $this->assertDatabaseCount('books', 0);
});

test('a digital book gets no copies even when a number is given', function () {
    $this->post(route('admin.books.store'), typedBookPayload(['type' => 'digital', 'copies' => 3]))
        ->assertRedirect(route('admin.books.index'));

    $book = Book::firstWhere('title', 'Buku Berjenis');

    expect($book->type)->toBe('digital')
        ->and($book->items()->count())->toBe(0)
        ->and(Storage::disk('local')->exists($book->file_path))->toBeTrue();
});

test('the type defaults to both when it is left out', function () {
    $this->post(route('admin.books.store'), typedBookPayload())
        ->assertRedirect(route('admin.books.index'));

    expect(Book::firstWhere('title', 'Buku Berjenis')->type)->toBe('keduanya');
});

test('an unknown type is rejected', function () {
    $this->post(route('admin.books.store'), typedBookPayload(['type' => 'audio']))
        ->assertSessionHasErrors('type');
});

test('the isbn is saved without hyphens', function (string $given, string $stored) {
    $this->post(route('admin.books.store'), typedBookPayload(['isbn' => $given]))
        ->assertSessionHasNoErrors();

    expect(Book::firstWhere('title', 'Buku Berjenis')->isbn)->toBe($stored);
})->with([
    ['978-3-16-148410-0', '9783161484100'],
    ['0-306-40615-2', '0306406152'],
    ['080442957X', '080442957X'],
]);

test('a wrong isbn is rejected', function (string $isbn) {
    $this->post(route('admin.books.store'), typedBookPayload(['isbn' => $isbn]))
        ->assertSessionHasErrors('isbn');

    $this->assertDatabaseCount('books', 0);
})->with(['9783161484101', '12345', 'abcdefghij']);

test('the isbn can be left empty', function () {
    $this->post(route('admin.books.store'), typedBookPayload(['isbn' => '']))
        ->assertSessionHasNoErrors();

    expect(Book::firstWhere('title', 'Buku Berjenis')->isbn)->toBeNull();
});

test('two books cannot share an isbn', function () {
    Book::factory()->create(['isbn' => '9783161484100']);

    $this->post(route('admin.books.store'), typedBookPayload(['isbn' => '978-3-16-148410-0']))
        ->assertSessionHasErrors('isbn');
});

test('a book can be saved again with its own isbn', function () {
    $book = Book::factory()->create();

    $this->put(route('admin.books.update', $book), [
        'category_id' => $book->category_id,
        'title' => 'Judul Baru',
        'author' => $book->author,
        'isbn' => $book->isbn,
    ])->assertSessionHasNoErrors()->assertRedirect(route('admin.books.index'));

    expect($book->refresh()->title)->toBe('Judul Baru');
});

test('switching a book to physical-only keeps its stored file', function () {
    $book = Book::factory()->create(['file_path' => 'books/lama.pdf']);

    $this->put(route('admin.books.update', $book), [
        'category_id' => $book->category_id,
        'title' => $book->title,
        'author' => $book->author,
        'type' => 'fisik',
    ])->assertSessionHasNoErrors();

    expect($book->refresh()->type)->toBe('fisik')
        ->and($book->file_path)->toBe('books/lama.pdf')
        ->and($book->hasDigital())->toBeFalse();
});

test('a physical-only book needs a file when it becomes digital', function () {
    $book = Book::factory()->physicalOnly()->create();

    $this->put(route('admin.books.update', $book), [
        'category_id' => $book->category_id,
        'title' => $book->title,
        'author' => $book->author,
        'type' => 'digital',
    ])->assertSessionHasErrors('file');

    expect($book->refresh()->type)->toBe('fisik');
});

test('a physical-only book can become digital with a file', function () {
    $book = Book::factory()->physicalOnly()->create();

    $this->put(route('admin.books.update', $book), [
        'category_id' => $book->category_id,
        'title' => $book->title,
        'author' => $book->author,
        'type' => 'digital',
        'file' => UploadedFile::fake()->create('baru.pdf', 500, 'application/pdf'),
    ])->assertSessionHasNoErrors();

    $book->refresh();

    expect($book->type)->toBe('digital')
        ->and($book->file_type)->toBe('pdf')
        ->and(Storage::disk('local')->exists($book->file_path))->toBeTrue();
});

test('the edit page hides the copies section for a digital book', function () {
    $digital = Book::factory()->digitalOnly()->create();
    $both = Book::factory()->create();

    $this->get(route('admin.books.edit', $digital))->assertOk()->assertDontSee('name="count"', false);
    $this->get(route('admin.books.edit', $both))->assertOk()->assertSee('name="count"', false);
});

test('copies cannot be added to a digital book', function () {
    $book = Book::factory()->digitalOnly()->create();

    $this->post(route('admin.books.items.store', $book), ['count' => 2])
        ->assertSessionHas('error');

    expect(BookItem::where('book_id', $book->id)->count())->toBe(0);
});
