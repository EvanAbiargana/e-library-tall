<?php

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

/**
 * Permintaan seperti yang dikirim DataTables lewat ajax.
 */
function datatableRows(string $routeName, array $query): array
{
    $response = test()->get(route($routeName, $query + ['draw' => 1, 'start' => 0, 'length' => 50]), [
        'X-Requested-With' => 'XMLHttpRequest',
        'Accept' => 'application/json',
    ])->assertOk();

    return $response->json('data');
}

test('admin can restore a deleted book', function () {
    $book = Book::factory()->create();
    $book->delete();

    $this->patch(route('admin.books.restore', $book))->assertSessionHas('success');

    $this->assertNotSoftDeleted('books', ['id' => $book->id]);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'restore_book', 'book_id' => $book->id]);
});

test('the books table lists active books by default and deleted books on request', function () {
    $active = Book::factory()->create(['title' => 'Buku Aktif']);
    $deleted = Book::factory()->create(['title' => 'Buku Dihapus']);
    $deleted->delete();

    expect(collect(datatableRows('admin.books.index', []))->pluck('title')->all())->toBe(['Buku Aktif'])
        ->and(collect(datatableRows('admin.books.index', ['trashed' => '1']))->pluck('title')->all())->toBe(['Buku Dihapus']);
});

test('admin can restore a deleted user and the user can log in again', function () {
    $user = User::factory()->create();
    $user->delete();

    expect(Auth::guard('web')->attempt(['email' => $user->email, 'password' => 'password']))->toBeFalse();

    $this->patch(route('admin.users.restore', $user))->assertSessionHas('success');

    $this->assertNotSoftDeleted('users', ['id' => $user->id]);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'restore_user']);
    expect(Auth::guard('web')->attempt(['email' => $user->email, 'password' => 'password']))->toBeTrue();
});

test('the users table lists deleted users on request', function () {
    $deleted = User::factory()->create(['name' => 'Anggota Lama']);
    $deleted->delete();

    expect(collect(datatableRows('admin.users.index', ['trashed' => '1']))->pluck('name')->all())->toBe(['Anggota Lama']);
});

test('the history page of a deleted item still opens', function () {
    $item = BookItem::factory()->create();
    $item->delete();

    $this->get(route('admin.items.show', $item))->assertOk()->assertSee($item->code);
});

test('admin can restore a deleted item', function () {
    $item = BookItem::factory()->create();
    $item->delete();

    $this->patch(route('admin.items.restore', $item))->assertSessionHas('success');

    $this->assertNotSoftDeleted('book_items', ['id' => $item->id]);
});

test('an item cannot be restored while its book is deleted', function () {
    $item = BookItem::factory()->create();
    $item->delete();
    $item->book->delete();

    $this->patch(route('admin.items.restore', $item))->assertSessionHas('error');

    $this->assertSoftDeleted('book_items', ['id' => $item->id]);
});

test('the book edit page lists deleted items with a restore button', function () {
    $item = BookItem::factory()->create();
    $item->delete();

    $this->get(route('admin.books.edit', $item->book))
        ->assertOk()
        ->assertSee(route('admin.items.restore', $item), false);
});

test('a category whose books are all deleted still cannot be deleted', function () {
    $category = Category::factory()->create();
    Book::factory()->for($category)->create()->delete();

    $this->delete(route('admin.categories.destroy', $category))->assertSessionHas('error');

    $this->assertDatabaseHas('categories', ['id' => $category->id]);
});

test('a batch whose items are all deleted still cannot be deleted', function () {
    $batch = BookBatch::factory()->create();
    BookItem::factory()->create(['batch_id' => $batch->id])->delete();

    $this->delete(route('admin.batches.destroy', $batch))->assertSessionHas('error');

    $this->assertDatabaseHas('book_batches', ['id' => $batch->id]);
});

test('a member cannot read a book that was deleted', function () {
    $member = User::factory()->create();
    $book = Book::factory()->create();
    $loan = Loan::factory()->active()->for($member)->for($book)->create();

    // Hapus langsung supaya aturan "masih ada peminjaman aktif" di controller tidak ikut diuji
    $book->delete();

    $this->actingAs($member)
        ->get(route('read.show', $loan))
        ->assertRedirect(route('my-loans.index'))
        ->assertSessionHas('error');
});
