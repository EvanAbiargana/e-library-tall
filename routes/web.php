<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\BookController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Manage\LoanController;
use App\Http\Controllers\Manage\ReportController;
use App\Http\Controllers\User\MyLoanController;
use App\Http\Controllers\User\ReadController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('locale/{locale}', LocaleController::class)->name('locale.switch');

Route::get('dashboard', DashboardController::class)->middleware('auth')->name('dashboard');

Route::middleware(['auth', 'role:user'])->group(function () {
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
        Route::resource('loans', LoanController::class)->only(['index', 'update']);
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/print', [ReportController::class, 'print'])->name('reports.print');
        Route::get('reports/excel', [ReportController::class, 'excel'])->name('reports.excel');
        Route::get('reports/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
    });
Route::middleware(['auth', 'role:petugas'])
    ->prefix('manage')
    ->name('manage.')
    ->group(function () {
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
        Route::resource('books', BookController::class)->except('show');
        Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
        Route::get('loans/{loan}/override', [LoanController::class, 'overrideForm'])->name('loans.override.form');
        Route::put('loans/{loan}/override', [LoanController::class, 'override'])->name('loans.override');
    });

require __DIR__.'/settings.php';
