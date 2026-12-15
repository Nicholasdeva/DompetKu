<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TransactionHistoryController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

Route::get('/sitemap.xml', function () {
    $loc = htmlspecialchars(route('login'), ENT_XML1 | ENT_QUOTES, 'UTF-8');

    $lines = [
        '<?xml version="1.0" encoding="UTF-8"?>',
        '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        '    <url>',
        '        <loc>'.$loc.'</loc>',
        '    </url>',
        '</urlset>',
    ];

    return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'application/xml']);
})->name('sitemap');

Route::view('/verify-email', 'auth.verify-otp')->name('verification.notice');

Route::middleware('guest')->group(function (): void {
    Route::view('/login', 'auth.login')->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:6,1');
    Route::view('/register', 'auth.register')->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:6,1');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile.update');
    Route::put('/settings/security', [SettingsController::class, 'updatePassword'])->middleware('throttle:6,1')->name('settings.password.update');
    Route::put('/settings/preferences', [SettingsController::class, 'updatePreferences'])->name('settings.preferences.update');
    Route::delete('/settings/account', [SettingsController::class, 'destroyAccount'])->middleware('throttle:6,1')->name('settings.account.destroy');

    Route::view('/transactions', 'transactions')->name('transactions');
    Route::view('/categories', 'categories')->name('categories');
    Route::view('/reports', 'reports')->name('reports');
    Route::get('/reports/export/pdf', [ReportExportController::class, 'pdf'])->name('reports.export.pdf');
    Route::get('/reports/export/excel', [ReportExportController::class, 'excel'])->name('reports.export.excel');

    Route::view('/history', 'history.index')->name('history');
    Route::get('/history/{transaction}', [TransactionHistoryController::class, 'show'])->whereNumber('transaction')->name('history.show');
});
