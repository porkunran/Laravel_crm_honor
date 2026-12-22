<?php

use App\Enums\PermissionName;
use App\Livewire\Access\People;
use App\Livewire\Access\Security;
use App\Livewire\Access\Teams;
use App\Livewire\Customers\Index as CustomerIndex;
use App\Livewire\Customers\Show as CustomerShow;
use App\Livewire\Dashboard\Home;
use App\Livewire\FollowUps\Index as FollowUpIndex;
use App\Livewire\Leads\Create as LeadCreate;
use App\Livewire\Leads\Index as LeadIndex;
use App\Livewire\Leads\Show as LeadShow;
use App\Livewire\Notifications\Index as NotificationIndex;
use App\Livewire\Pipeline\Board;
use App\Livewire\Projects\Index as ProjectIndex;
use App\Livewire\Settings\AuditLog;
use App\Livewire\Settings\General;
use App\Livewire\Settings\Lists;
use App\Livewire\Settings\Locations;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'ready'])->group(function () {
    Route::get('/', Home::class)->name('home');
    Route::get('/security', Security::class)->name('security');

    Route::get('/leads', LeadIndex::class)->name('leads.index');
    Route::get('/leads/new', LeadCreate::class)->name('leads.create');
    Route::get('/leads/{lead}', LeadShow::class)->whereNumber('lead')->name('leads.show');
    Route::get('/customers', CustomerIndex::class)->name('customers.index');
    Route::get('/customers/{customer}', CustomerShow::class)->whereNumber('customer')->name('customers.show');
    Route::get('/pipeline', Board::class)->name('pipeline');
    Route::get('/follow-ups', FollowUpIndex::class)->name('follow-ups');
    Route::get('/projects', ProjectIndex::class)->name('projects');
    Route::get('/notifications', NotificationIndex::class)->name('notifications');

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
