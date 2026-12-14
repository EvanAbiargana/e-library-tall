<?php

use App\Models\User;

$protectedPages = [
    'dashboard',
    'my-loans.index',
    'manage.loans.index',
    'manage.analytics.index',
    'manage.reports.index',
    'admin.books.index',
    'admin.users.index',
    'admin.categories.index',
    'admin.activity-logs.index',
];

$staffPages = ['manage.loans.index', 'manage.analytics.index', 'manage.reports.index'];
$adminPages = ['admin.books.index', 'admin.users.index', 'admin.categories.index', 'admin.activity-logs.index'];

test('guests are redirected to the login page', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with($protectedPages);

test('regular members cannot open staff or admin pages', function (string $route) {
    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertForbidden();
})->with(array_merge($staffPages, $adminPages));

test('petugas can open staff pages', function (string $route) {
    $this->actingAs(User::factory()->petugas()->create())
        ->get(route($route))
        ->assertOk();
})->with($staffPages);

test('petugas cannot open admin pages', function (string $route) {
    $this->actingAs(User::factory()->petugas()->create())
        ->get(route($route))
        ->assertForbidden();
})->with($adminPages);

test('admin can open staff and admin pages', function (string $route) {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route($route))
        ->assertOk();
})->with(array_merge($staffPages, $adminPages));

test('only regular members can open the my-loans page', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role]))
        ->get(route('my-loans.index'))
        ->assertForbidden();
})->with(['admin', 'petugas']);

test('regular members can open the my-loans page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('my-loans.index'))
        ->assertOk();
});

test('deactivated accounts are logged out and sent to the login page', function () {
    $user = User::factory()->create(['is_active' => false]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('deactivated staff are blocked by the role check too', function () {
    $this->actingAs(User::factory()->admin()->create(['is_active' => false]))
        ->get(route('admin.books.index'))
        ->assertRedirect(route('login'));
});
