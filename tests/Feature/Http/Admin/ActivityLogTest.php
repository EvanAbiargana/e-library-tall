<?php

use App\Models\ActivityLog;
use App\Models\User;

test('admin can open the activity log page', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.activity-logs.index'))
        ->assertOk();
});

test('a successful login is recorded', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'activity' => 'login']);
});

test('a logout is recorded', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('logout'));

    $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'activity' => 'logout']);
});

test('ActivityLog::record stores the acting user and description', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    ActivityLog::record('contoh_aksi', 'Deskripsi contoh');

    $this->assertDatabaseHas('activity_logs', [
        'user_id' => $user->id,
        'activity' => 'contoh_aksi',
        'description' => 'Deskripsi contoh',
    ]);
});

test('deleting a user keeps their logs and still shows who it was', function () {
    $user = User::factory()->create();
    $log = ActivityLog::create(['user_id' => $user->id, 'activity' => 'login']);

    $user->delete();

    $this->assertDatabaseHas('activity_logs', ['id' => $log->id, 'user_id' => $user->id]);
    expect($log->fresh()->user->is($user))->toBeTrue();
});
