<?php

use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

function validUserData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Anggota Baru',
        'email' => 'baru@example.com',
        'role' => 'user',
        'phone' => '08123456789',
        'address' => 'Jl. Contoh No. 1',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'is_active' => '1',
    ], $overrides);
}

test('admin can open the create and edit user pages', function () {
    $user = User::factory()->create();

    $this->get(route('admin.users.create'))->assertOk();
    $this->get(route('admin.users.edit', $user))->assertOk();
});

test('admin can create a user with any role', function (string $role) {
    $this->post(route('admin.users.store'), validUserData(['role' => $role]))
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('users', ['email' => 'baru@example.com', 'role' => $role, 'is_active' => true]);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'create_user']);
})->with(['admin', 'petugas', 'user']);

test('user form rejects invalid input', function (array $override, string $field) {
    $this->post(route('admin.users.store'), validUserData($override))
        ->assertSessionHasErrors($field);
})->with([
    'invalid email' => [['email' => 'bukan-email'], 'email'],
    'invalid role' => [['role' => 'superadmin'], 'role'],
    'no phone' => [['phone' => ''], 'phone'],
    'no address' => [['address' => ''], 'address'],
    'password not confirmed' => [['password_confirmation' => 'beda'], 'password'],
]);

test('email must be unique', function () {
    User::factory()->create(['email' => 'baru@example.com']);

    $this->post(route('admin.users.store'), validUserData())
        ->assertSessionHasErrors('email');
});

test('admin can update another user', function () {
    $user = User::factory()->create(['role' => 'user']);

    $this->put(route('admin.users.update', $user), validUserData([
        'name' => 'Nama Baru',
        'email' => $user->email,
        'role' => 'petugas',
        'password' => '',
        'password_confirmation' => '',
    ]))->assertRedirect(route('admin.users.index'));

    $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Nama Baru', 'role' => 'petugas']);
});

test('leaving the password blank keeps the old password', function () {
    $user = User::factory()->create(['password' => Hash::make('rahasia-lama')]);

    $this->put(route('admin.users.update', $user), validUserData([
        'email' => $user->email,
        'password' => '',
        'password_confirmation' => '',
    ]));

    expect(Hash::check('rahasia-lama', $user->refresh()->password))->toBeTrue();
});

test('admin cannot lower their own role or deactivate themselves via the edit form', function () {
    $this->put(route('admin.users.update', $this->admin), validUserData([
        'email' => $this->admin->email,
        'role' => 'user',
        'is_active' => '0',
        'password' => '',
        'password_confirmation' => '',
    ]));

    $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'role' => 'admin', 'is_active' => true]);
});

test('admin can deactivate and reactivate another user', function () {
    $user = User::factory()->create();

    $this->patch(route('admin.users.toggle', $user))->assertSessionHas('success');
    $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => false]);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'deactivate_user']);

    $this->patch(route('admin.users.toggle', $user));
    $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => true]);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'activate_user']);
});

test('admin cannot deactivate their own account', function () {
    $this->patch(route('admin.users.toggle', $this->admin))->assertSessionHas('error');

    $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'is_active' => true]);
});

test('admin can delete a user without open loans', function () {
    $user = User::factory()->create();

    $this->delete(route('admin.users.destroy', $user))->assertSessionHas('success');

    $this->assertDatabaseMissing('users', ['id' => $user->id]);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'delete_user']);
});

test('admin cannot delete their own account', function () {
    $this->delete(route('admin.users.destroy', $this->admin))->assertSessionHas('error');

    $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
});

test('a user with pending or active loans cannot be deleted', function () {
    $loan = Loan::factory()->create();

    $this->delete(route('admin.users.destroy', $loan->user))->assertSessionHas('error');

    $this->assertDatabaseHas('users', ['id' => $loan->user_id]);
});
