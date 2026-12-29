<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\BookBatchController;
use App\Http\Controllers\Admin\BookController;
use App\Http\Controllers\Admin\BookItemController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\ItemLabelController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Manage\AnalyticsController;
use App\Http\Controllers\Manage\AnalyticsExportController;
use App\Http\Controllers\Manage\CirculationController;
use App\Http\Controllers\Manage\ClearanceController;
use App\Http\Controllers\Manage\FineController;
use App\Http\Controllers\Manage\LoanController;
use App\Http\Controllers\Manage\MemberController;
use App\Http\Controllers\Manage\ReportController;
use App\Http\Controllers\Manage\StockOpnameController;
use App\Http\Controllers\Manage\VisitController;
use App\Http\Controllers\Manage\WalkInLoanController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\User\MyLoanController;
use App\Http\Controllers\User\ReadController;
use App\Http\Controllers\User\ReservationController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('locale/{locale}', LocaleController::class)->name('locale.switch');

Route::get('dashboard', DashboardController::class)->middleware('auth')->name('dashboard');

Route::middleware('auth')->prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::post('read-all', [NotificationController::class, 'readAll'])->name('read-all');
    Route::post('{notification}/read', [NotificationController::class, 'read'])->name('read');
});

Route::middleware(['auth', 'role:user'])->group(function () {
    Route::get('my-card', fn () => view('member-card', ['member' => auth()->user()]))->name('my-card');
    Route::post('my-loans/{loan}/renew', [MyLoanController::class, 'renew'])->name('my-loans.renew');
    Route::post('reservations', [ReservationController::class, 'store'])->name('reservations.store');
    Route::delete('reservations/{reservation}', [ReservationController::class, 'destroy'])->name('reservations.destroy');
    Route::resource('my-loans', MyLoanController::class)
        ->only(['index', 'store', 'destroy'])
        ->parameters(['my-loans' => 'loan']);

    Route::get('read/{loan}', [ReadController::class, 'show'])->name('read.show');
    Route::get('read/{loan}/stream', [ReadController::class, 'stream'])->name('read.stream');
});

Route::middleware(['auth', 'role:admin,petugas'])
    ->prefix('manage')
    ->name('manage.')
    ->group(function () {
        Route::get('members/{user}/card', fn (User $user) => view('member-card', ['member' => $user]))->name('members.card');
        Route::get('members/{user}/clearance', ClearanceController::class)->name('members.clearance');
        Route::get('visits', [VisitController::class, 'index'])->name('visits.index');
        Route::post('visits', [VisitController::class, 'store'])->name('visits.store');
        Route::resource('loans', LoanController::class)->only(['index', 'update']);
        Route::get('walk-in', [WalkInLoanController::class, 'create'])->name('walk-in.create');
        Route::post('walk-in', [WalkInLoanController::class, 'store'])->name('walk-in.store');
        Route::get('circulation', [CirculationController::class, 'index'])->name('circulation.index');
        Route::post('circulation/{loan}/handover', [CirculationController::class, 'handover'])->name('circulation.handover');
        Route::post('circulation/{loan}/return', [CirculationController::class, 'returnBook'])->name('circulation.return');
        Route::post('circulation/{loan}/lost', [CirculationController::class, 'markLost'])->name('circulation.lost');
        Route::get('opname', [StockOpnameController::class, 'index'])->name('opname.index');
        Route::post('opname', [StockOpnameController::class, 'store'])->name('opname.store');
        Route::get('opname/{opname}', [StockOpnameController::class, 'show'])->name('opname.show');
        Route::post('opname/{opname}/scan', [StockOpnameController::class, 'scan'])->name('opname.scan');
        Route::post('opname/{opname}/finish', [StockOpnameController::class, 'finish'])->name('opname.finish');
        Route::get('fines', [FineController::class, 'index'])->name('fines.index');
        Route::post('fines/{loan}/pay', [FineController::class, 'pay'])->name('fines.pay');
        Route::get('analytics', AnalyticsController::class)->name('analytics.index');
        Route::get('analytics/members/{member}', MemberController::class)->name('analytics.members.show');
        Route::get('analytics/excel', [AnalyticsExportController::class, 'excel'])->name('analytics.excel');
        Route::get('analytics/pdf', [AnalyticsExportController::class, 'pdf'])->name('analytics.pdf');
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/print', [ReportController::class, 'print'])->name('reports.print');
        Route::get('reports/excel', [ReportController::class, 'excel'])->name('reports.excel');
        Route::get('reports/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
    });

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::resource('categories', CategoryController::class)->except('show');
        Route::resource('users', UserController::class)->except('show');
        Route::patch('users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        Route::patch('users/{user}/restore', [UserController::class, 'restore'])->withTrashed()->name('users.restore');
        Route::resource('books', BookController::class)->except('show');
        Route::patch('books/{book}/restore', [BookController::class, 'restore'])->withTrashed()->name('books.restore');
        Route::get('books/{book}/detail', [BookController::class, 'detail'])->withTrashed()->name('books.detail');
        Route::resource('batches', BookBatchController::class)->only(['index', 'store', 'edit', 'update', 'destroy']);
        Route::post('batches/{batch}/items', [BookBatchController::class, 'addItems'])->name('batches.items.store');
        Route::post('books/{book}/items', [BookItemController::class, 'store'])->name('books.items.store');
        Route::patch('items/{item}', [BookItemController::class, 'update'])->name('items.update');
        Route::get('items/{item}', [BookItemController::class, 'show'])->withTrashed()->name('items.show');
        Route::patch('items/{item}/restore', [BookItemController::class, 'restore'])->withTrashed()->name('items.restore');
        Route::delete('items/{item}', [BookItemController::class, 'destroy'])->name('items.destroy');
        Route::get('books/{book}/labels', [ItemLabelController::class, 'book'])->name('books.labels');
        Route::get('batches/{batch}/labels', [ItemLabelController::class, 'batch'])->name('batches.labels');
        Route::get('items/{item}/label', [ItemLabelController::class, 'item'])->name('items.label');
        Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
        Route::get('import', [ImportController::class, 'create'])->name('import.create');
        Route::post('import', [ImportController::class, 'store'])->name('import.store');
        Route::get('import/template/{type}', [ImportController::class, 'template'])->name('import.template');
        Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
        Route::get('loans/{loan}/override', [LoanController::class, 'overrideForm'])->name('loans.override.form');
        Route::put('loans/{loan}/override', [LoanController::class, 'override'])->name('loans.override');
    });

Route::get('/tes-error', fn () => throw new Exception('Tes Ignition'));

require __DIR__.'/settings.php';
