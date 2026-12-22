<?php

use App\Enums\PermissionName;
use App\Livewire\Access\People;
use App\Livewire\Access\Security;
use App\Livewire\Access\Teams;
use App\Livewire\Dashboard\Home;
use App\Livewire\Settings\AuditLog;
use App\Livewire\Settings\General;
use App\Livewire\Settings\Lists;
use App\Livewire\Settings\Locations;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'ready'])->group(function () {
    Route::get('/', Home::class)->name('home');
    Route::get('/security', Security::class)->name('security');

    Route::get('/people', People::class)->name('people');
    Route::get('/teams', Teams::class)->name('teams');

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', General::class)->name('general');
        Route::get('/lists/{group:key?}', Lists::class)->name('lists');
        Route::get('/locations', Locations::class)->name('locations');
        Route::get('/audit', AuditLog::class)->name('audit');
    });

    Route::view('/styleguide', 'styleguide.index')->middleware('can:'.PermissionName::ViewStyleguide->value)->name('styleguide');

    // Lets an open page pick up the new CSRF token after signing in again in another tab.
    Route::get('/session', fn () => response()->json(['token' => csrf_token(), 'user' => auth()->id()]))->name('session');
});
