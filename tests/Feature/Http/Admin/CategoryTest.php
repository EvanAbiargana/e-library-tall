<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());
});

test('admin can open the create and edit category pages', function () {
    $category = Category::factory()->create();

    $this->get(route('admin.categories.create'))->assertOk();
    $this->get(route('admin.categories.edit', $category))->assertOk();
});

test('admin can create a category', function () {
    $this->post(route('admin.categories.store'), ['name' => 'Sains Komputer'])
        ->assertRedirect(route('admin.categories.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('categories', ['name' => 'Sains Komputer', 'slug' => 'sains-komputer']);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'create_category']);
});

test('category name is required and must be unique', function () {
    Category::factory()->create(['name' => 'Fiksi', 'slug' => 'fiksi']);

    $this->post(route('admin.categories.store'), ['name' => ''])->assertSessionHasErrors('name');
    $this->post(route('admin.categories.store'), ['name' => 'Fiksi'])->assertSessionHasErrors('name');

    $this->assertDatabaseCount('categories', 1);
});

test('admin can rename a category and the slug follows', function () {
    $category = Category::factory()->create(['name' => 'Lama', 'slug' => 'lama']);

    $this->put(route('admin.categories.update', $category), ['name' => 'Baru Sekali'])
        ->assertRedirect(route('admin.categories.index'));

    $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Baru Sekali', 'slug' => 'baru-sekali']);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'update_category']);
});

test('a category can be saved again with its own name', function () {
    $category = Category::factory()->create(['name' => 'Sejarah', 'slug' => 'sejarah']);

    $this->put(route('admin.categories.update', $category), ['name' => 'Sejarah'])
        ->assertSessionHasNoErrors();
});

test('admin can delete an empty category', function () {
    $category = Category::factory()->create();

    $this->delete(route('admin.categories.destroy', $category))
        ->assertSessionHas('success');

    $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'delete_category']);
});

test('a category that still has books cannot be deleted', function () {
    $category = Category::factory()->create();
    Book::factory()->for($category)->create();

    $this->delete(route('admin.categories.destroy', $category))
        ->assertSessionHas('error');

    $this->assertDatabaseHas('categories', ['id' => $category->id]);
});
