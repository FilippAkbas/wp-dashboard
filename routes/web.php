<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\SiteCloneController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SiteSettingController;
use App\Http\Controllers\PluginLibraryController;
use Illuminate\Support\Facades\Route;

// Auth
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
});

Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

// Dashboard (requires auth)
Route::middleware('auth')->group(function () {
    Route::redirect('/', '/sites');

    Route::get('/sites', [SiteController::class, 'index'])->name('sites.index');
    Route::post('/sites', [SiteController::class, 'store'])->name('sites.store');
    Route::delete('/sites/{domain}', [SiteController::class, 'destroy'])->name('sites.destroy');
    Route::post('/sites/{domain}/start', [SiteController::class, 'start'])->name('sites.start');
    Route::post('/sites/{domain}/stop', [SiteController::class, 'stop'])->name('sites.stop');
    Route::post('/sites/{domain}/clear-cache', [SiteController::class, 'clearCache'])->name('sites.clear-cache');
    Route::get('/sites/{domain}/wp-login', [SiteController::class, 'wpLogin'])->name('sites.wp-login');
    Route::post('/sites/{domain}/settings', [SiteSettingController::class, 'update'])->name('sites.settings.update');
    Route::post('/sites/{domain}/theme', [SiteController::class, 'activateTheme'])->name('sites.theme');

    // Clone management
    Route::post('/sites/{domain}/clone/link', [SiteCloneController::class, 'link'])->name('sites.clone.link');
    Route::delete('/sites/{domain}/clone/link', [SiteCloneController::class, 'unlink'])->name('sites.clone.unlink');
    Route::post('/sites/{domain}/clone/sync', [SiteCloneController::class, 'sync'])->name('sites.clone.sync');
    Route::post('/sites/{domain}/clone/overrides', [SiteCloneController::class, 'storeOverride'])->name('sites.clone.overrides.store');
    Route::delete('/sites/{domain}/clone/overrides/{option}', [SiteCloneController::class, 'destroyOverride'])->name('sites.clone.overrides.destroy');
    Route::get('/sites/{domain}/clone/overrides/capture', [SiteCloneController::class, 'captureValue'])->name('sites.clone.overrides.capture');

    // Plugin library
    Route::get('/plugin-library', [PluginLibraryController::class, 'index'])->name('plugin-library.index');
    Route::post('/plugin-library', [PluginLibraryController::class, 'store'])->name('plugin-library.store');
    Route::put('/plugin-library/{slug}', [PluginLibraryController::class, 'update'])->name('plugin-library.update');
    Route::delete('/plugin-library/{slug}', [PluginLibraryController::class, 'destroy'])->name('plugin-library.destroy');
});
