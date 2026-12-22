<?php

use App\Enums\PermissionName;
use App\Http\Controllers\BookingDocumentController;
use App\Http\Controllers\ImportErrorsController;
use App\Http\Controllers\ImportTemplateController;
use App\Http\Controllers\ProjectMediaController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\UnitTemplateController;
use App\Http\Controllers\VisitExportController;
use App\Livewire\Access\People;
use App\Livewire\Access\Security;
use App\Livewire\Access\Teams;
use App\Livewire\Bookings\Index as BookingIndex;
use App\Livewire\Bookings\Show as BookingShow;
use App\Livewire\Customers\Index as CustomerIndex;
use App\Livewire\Customers\Show as CustomerShow;
use App\Livewire\Dashboard\Home;
use App\Livewire\FollowUps\Index as FollowUpIndex;
use App\Livewire\Imports\Index as ImportIndex;
use App\Livewire\Imports\Show as ImportShow;
use App\Livewire\Integrations\Index as IntegrationIndex;
use App\Livewire\Leads\Create as LeadCreate;
use App\Livewire\Leads\Index as LeadIndex;
use App\Livewire\Leads\Show as LeadShow;
use App\Livewire\Marketing\Index as MarketingIndex;
use App\Livewire\Matches\Index as MatchIndex;
use App\Livewire\Notifications\Index as NotificationIndex;
use App\Livewire\Partners\Index as PartnerIndex;
use App\Livewire\Pipeline\Board;
use App\Livewire\Projects\Index as ProjectIndex;
use App\Livewire\Projects\Setup as ProjectSetup;
use App\Livewire\Projects\Show as ProjectShow;
use App\Livewire\Reports\Growth;
use App\Livewire\Reports\Records;
use App\Livewire\Reports\WinLoss;
use App\Livewire\Settings\AuditLog;
use App\Livewire\Settings\CustomFields;
use App\Livewire\Settings\General;
use App\Livewire\Settings\Lists;
use App\Livewire\Settings\Locations;
use App\Livewire\Settings\Sources;
use App\Livewire\Visits\Index as VisitIndex;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'ready'])->group(function () {
    Route::get('/', Home::class)->name('home');
    Route::get('/security', Security::class)->name('security');

    Route::get('/leads', LeadIndex::class)->name('leads.index');
    Route::get('/leads/new', LeadCreate::class)->name('leads.create');
    Route::get('/leads/{lead}', LeadShow::class)->whereNumber('lead')->name('leads.show');
    Route::get('/imports', ImportIndex::class)->name('imports');
    Route::get('/imports/template/{kind}', ImportTemplateController::class)->name('imports.template');
    Route::get('/imports/{import}', ImportShow::class)->whereNumber('import')->name('imports.show');
    Route::get('/imports/{import}/errors', ImportErrorsController::class)->whereNumber('import')->middleware('throttle:exports')->name('imports.errors');
    Route::get('/customers', CustomerIndex::class)->name('customers.index');
    Route::get('/customers/{customer}', CustomerShow::class)->whereNumber('customer')->name('customers.show');
    Route::get('/pipeline', Board::class)->name('pipeline');
    Route::get('/follow-ups', FollowUpIndex::class)->name('follow-ups');
    Route::get('/matches', MatchIndex::class)->name('matches');
    Route::get('/visits', VisitIndex::class)->name('visits');
    Route::get('/visits/export', VisitExportController::class)->middleware('throttle:exports')->name('visits.export');
    Route::get('/projects', ProjectIndex::class)->name('projects');
    Route::get('/projects/new', ProjectSetup::class)->name('projects.create');
    Route::get('/projects/{project}', ProjectShow::class)->whereNumber('project')->name('projects.show');
    Route::get('/projects/{project}/setup', ProjectSetup::class)->whereNumber('project')->name('projects.setup');
    Route::get('/projects/{project}/media/{media}', ProjectMediaController::class)->scopeBindings()->name('projects.media');
    Route::get('/projects/{project}/units/template', UnitTemplateController::class)->name('projects.units.template');
    Route::get('/bookings/{booking}/documents/{document}', BookingDocumentController::class)->scopeBindings()->middleware('throttle:exports')->name('bookings.document');
    Route::get('/bookings', BookingIndex::class)->name('bookings.index');
    Route::get('/bookings/{booking}', BookingShow::class)->whereNumber('booking')->name('bookings.show');

    Route::get('/brokers', PartnerIndex::class)->name('partners');

    Route::get('/notifications', NotificationIndex::class)->name('notifications');

    Route::get('/reports', Growth::class)->name('reports');
    Route::get('/reports/win-loss', WinLoss::class)->name('reports.win-loss');
    Route::get('/reports/marketing', MarketingIndex::class)->name('reports.marketing');
    Route::get('/reports/records', Records::class)->name('reports.records');
    Route::get('/reports/records/export', ReportExportController::class)->middleware('throttle:exports')->name('reports.export');

    Route::get('/people', People::class)->name('people');
    Route::get('/teams', Teams::class)->name('teams');

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', General::class)->name('general');
        Route::get('/lists/{group:key?}', Lists::class)->name('lists');
        Route::get('/sources', Sources::class)->name('sources');
        Route::get('/fields', CustomFields::class)->name('fields');
        Route::get('/locations', Locations::class)->name('locations');
        Route::get('/integrations', IntegrationIndex::class)->name('integrations');
        Route::get('/audit', AuditLog::class)->name('audit');
    });

    Route::view('/styleguide', 'styleguide.index')->middleware('can:'.PermissionName::ViewStyleguide->value)->name('styleguide');

    // Lets an open page pick up the new CSRF token after signing in again in another tab.
    Route::get('/session', fn () => response()->json(['token' => csrf_token(), 'user' => auth()->id()]))->name('session');
});
