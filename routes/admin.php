<?php

use App\Http\Controllers\Admin\AuthenticatedSessionController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::middleware('guest:admin')->group(function () {
        Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('admin.login');
        Route::post('login', [AuthenticatedSessionController::class, 'store']);
    });

    Route::middleware('auth:admin')->group(function () {
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('admin.logout');

        // Filament's own user-menu "log out" link always resolves
        // filament.admin.auth.logout (see AdminPanelProvider — the panel
        // only registers a login page to satisfy Filament's internal
        // getLoginUrl() plumbing, see PanelLoginRedirect). Same controller
        // action under the name Filament's UI expects, so the topbar
        // "log out" button works without a second login system.
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('filament.admin.auth.logout');
    });
});
