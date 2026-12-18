<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;

test('factories build a valid book with category, and loan with user and book', function () {
    $loan = Loan::factory()->create();

    $this->assertDatabaseCount('loans', 1);
    $this->assertDatabaseHas('books', ['id' => $loan->book_id]);
    $this->assertDatabaseHas('categories', ['id' => $loan->book->category_id]);
    $this->assertDatabaseHas('users', ['id' => $loan->user_id, 'role' => 'user']);
});

test('model relationships are connected', function () {
    $category = Category::factory()->create();
    $book = Book::factory()->for($category)->create();
    $loan = Loan::factory()->for($book)->create();

    expect($book->category->is($category))->toBeTrue()
        ->and($category->books)->toHaveCount(1)
        ->and($book->loans->first()->is($loan))->toBeTrue()
        ->and($loan->user->loans->first()->is($loan))->toBeTrue()
        ->and($category->loans)->toHaveCount(1);
});

test('database seeder creates one account for each role', function () {
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('users', 3);
    $this->assertDatabaseHas('users', ['email' => 'admin@example.com', 'role' => 'admin', 'is_active' => true]);
    $this->assertDatabaseHas('users', ['email' => 'petugas@example.com', 'role' => 'petugas']);
    $this->assertDatabaseHas('users', ['email' => 'user@example.com', 'role' => 'user']);

    $admin = User::where('email', 'admin@example.com')->firstOrFail();
    expect(Hash::check('12345678', $admin->password))->toBeTrue();
});

test('demo seeders create nothing in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoSeeder::class);

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('books', 0);
});

test('running the seeder twice does not duplicate accounts', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('users', 3);
});

test('deleting a book keeps its loans (soft delete)', function () {
    $loan = Loan::factory()->create();

    $loan->book->delete();

    $this->assertDatabaseHas('loans', ['id' => $loan->id]);
    $this->assertSoftDeleted('books', ['id' => $loan->book_id]);
});

test('the database refuses to really delete a book that still has loans', function () {
    $loan = Loan::factory()->create();

    expect(fn () => $loan->book->forceDelete())->toThrow(QueryException::class);

    $this->assertDatabaseHas('loans', ['id' => $loan->id]);
});

test('deleting a petugas keeps the loan and who approved it', function () {
    $loan = Loan::factory()->active()->create();
    $petugasId = $loan->approved_by;

    User::findOrFail($petugasId)->delete();

    $this->assertDatabaseHas('loans', ['id' => $loan->id, 'approved_by' => $petugasId]);
    expect($loan->fresh()->approver->id)->toBe($petugasId);
});

test('category name must be unique at the database level', function () {
    Category::factory()->create(['name' => 'Fiksi', 'slug' => 'fiksi']);

    expect(fn () => Category::factory()->create(['name' => 'Fiksi', 'slug' => 'fiksi-2']))
        ->toThrow(QueryException::class);
});
