<?php

use App\Models\Loan;
use App\Models\User;
use App\Support\LibrarySettings;

test('admin mengubah pengaturan', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $data = ['holidays' => "2026-12-31\n2027-01-01"];

    foreach (LibrarySettings::NUMBERS as $key) {
        $data[str_replace('.', '_', $key)] = 2;
    }

    $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk();
    $this->actingAs($admin)->put(route('admin.settings.update'), $data)->assertSessionHasNoErrors();

    config(['library.pickup_days' => 9]);
    LibrarySettings::apply();

    expect(config('library.pickup_days'))->toBe(2)
        ->and(LibrarySettings::addOpenDays(now()->parse('2026-12-30'), 1)->toDateString())->toBe('2027-01-04');
});

test('hari libur tidak didenda', function () {
    config(['library.holidays' => ['2026-12-31']]);
    $loan = new Loan(['expires_at' => '2026-12-30 10:00']);
    $loan->book_item_id = 1;

    expect($loan->lateFineAt(now()->parse('2027-01-01 10:00')))->toBe((int) config('library.fine.late_per_day'));
});

test('kartu anggota dikenali dari NIS', function () {
    $member = User::factory()->create(['member_no' => '12345']);

    $this->actingAs($member)->get(route('my-card'))->assertOk()->assertSee('12345');
    expect(User::findByCardCode('12345')?->id)->toBe($member->id);
});
