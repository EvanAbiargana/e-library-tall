<?php

use App\Models\User;

test('tombol kembali ke atas tampil untuk admin, tidak untuk anggota', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->get(route('admin.books.index'))->assertSee('data-back-to-top', false);

    $this->actingAs(User::factory()->create(['role' => 'user']))
        ->get(route('my-loans.index'))->assertDontSee('data-back-to-top', false);
});

test('petugas mendapat tombol kembali ke atas', function () {
    $this->actingAs(User::factory()->petugas()->create())
        ->get(route('manage.loans.index'))->assertSee('data-back-to-top', false);
});
