<?php

use App\Exports\AnalyticsExport;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;

function downloadAs(string $role, string $route, array $query = [])
{
    test()->actingAs(User::factory()->create(['role' => $role]));

    return test()->get(route($route, $query));
}

test('guests are sent to the login page', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with(['manage.analytics.excel', 'manage.analytics.pdf']);

test('regular members cannot export analytics', function (string $route) {
    downloadAs('user', $route)->assertForbidden();
})->with(['manage.analytics.excel', 'manage.analytics.pdf']);

test('petugas gets an excel file without the admin-only sheets', function () {
    Excel::fake();
    $this->freezeSecond();

    downloadAs('petugas', 'manage.analytics.excel')->assertOk();

    Excel::assertDownloaded(
        'analitik-peminjaman-'.now()->format('Ymd-His').'.xlsx',
        fn (AnalyticsExport $export) => count($export->sheets()) === 14,
    );
});

test('admin gets three more sheets: logins and reading', function () {
    Excel::fake();
    $this->freezeSecond();

    downloadAs('admin', 'manage.analytics.excel')->assertOk();

    Excel::assertDownloaded(
        'analitik-peminjaman-'.now()->format('Ymd-His').'.xlsx',
        fn (AnalyticsExport $export) => count($export->sheets()) === 17,
    );
});

test('the pdf is generated', function (string $role) {
    downloadAs($role, 'manage.analytics.pdf')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
})->with(['petugas', 'admin']);

test('exports follow the same period validation as the page', function (string $route) {
    downloadAs('petugas', $route, ['period' => 'custom', 'from' => '2026-03-10', 'to' => '2026-03-01'])
        ->assertSessionHasErrors('to');
})->with(['manage.analytics.excel', 'manage.analytics.pdf']);

test('exports are written to the activity log', function () {
    Excel::fake();

    downloadAs('petugas', 'manage.analytics.excel');
    downloadAs('petugas', 'manage.analytics.pdf');

    $this->assertDatabaseHas('activity_logs', ['activity' => 'export_analytics_excel']);
    $this->assertDatabaseHas('activity_logs', ['activity' => 'export_analytics_pdf']);
});
