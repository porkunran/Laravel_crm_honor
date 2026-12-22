<?php

use App\Actions\Bookings\AddBookingDocument;
use App\Actions\Bookings\CancelBooking;
use App\Actions\Customers\EraseCustomer;
use App\Actions\Customers\SetDoNotContact;
use App\Actions\Imports\CheckImport;
use App\Actions\Imports\StartImport;
use App\Enums\EventStatus;
use App\Enums\ImportKind;
use App\Enums\IntegrationKind;
use App\Livewire\Customers\Index;
use App\Livewire\Customers\Show;
use App\Livewire\Imports\Show as ImportScreen;
use App\Models\Consent;
use App\Models\Customer;
use App\Models\InboundEvent;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\WhatsAppMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** @return list<string> every column of the database that still names Zubaida */
function traces(): array
{
    $found = [];

    foreach (DB::select("select table_name as t, column_name as c from information_schema.columns where table_schema = database() and data_type in ('varchar','char','text','mediumtext','longtext','json')") as $column) {
        foreach (['Zubaida', '9841122334', 'zubaida@'] as $detail) {
            if (DB::table($column->t)->whereRaw("cast(`{$column->c}` as char) like ?", ["%{$detail}%"])->exists()) {
                $found[] = "{$column->t}.{$column->c}: {$detail}";
            }
        }
    }

    return $found;
}

beforeEach(function () {
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->lead = enquire(['name' => 'Zubaida Unique', 'mobile' => '98411 22334', 'email' => 'zubaida@example.com', 'message' => 'Zubaida wants a call'], $this->priya);
    $this->customer = $this->lead->customer;
});

test('a new enquiry records where consent came from, once', function () {
    enquire(['mobile' => '98411 22334', 'project_id' => projectWithUnits('A1')->id], $this->priya);

    expect($this->customer->consents()->where('channel', Consent::ENQUIRY)->whereNull('withdrawn_at')->count())->toBe(1);
    $this->actingAs($this->priya)->get(route('customers.show', $this->customer))->assertSee('Consent')->assertSee(source()->name);
});

test('asking not to be contacted withdraws consent', function () {
    app(SetDoNotContact::class)->handle($this->customer, true, $this->priya);

    expect($this->customer->consents()->whereNull('withdrawn_at')->count())->toBe(0);
});

test('erasing leaves no trace of the person in any table, and keeps the lead', function () {
    $this->customer->update(['name' => 'Zubaida Unique K']);
    app(EraseCustomer::class)->handle($this->customer, admin());

    expect(traces())->toBe([])
        ->and($this->customer->fresh())->name->toBe(EraseCustomer::NAME)->email->toBeNull()->erased_at->not->toBeNull()->do_not_contact_at->not->toBeNull()
        ->and($this->lead->fresh()->closed_at)->not->toBeNull()
        ->and($this->customer->consents()->whereNull('withdrawn_at')->count())->toBe(0);
    $this->assertDatabaseHas('activity_log', ['event' => 'erased', 'subject_id' => $this->customer->id]);

    // The number is free: a new enquiry is a new customer.
    expect(enquire(['mobile' => '98411 22334'], $this->priya)->customer_id)->not->toBe($this->customer->id);
});

test('an erased customer opens without errors, but cannot be changed or found', function () {
    $admin = admin();
    app(EraseCustomer::class)->handle($this->customer, $admin);

    $this->actingAs($admin)->get(route('customers.show', $this->customer))->assertOk()->assertSee('Mobile erased')->assertDontSee('Edit details')->assertDontSee('Allow contact again');
    $this->get(route('leads.show', $this->lead))->assertOk();
    Livewire::test(Index::class)->assertViewHas('customers', fn ($customers) => $customers->isEmpty());
    expect(fn () => app(SetDoNotContact::class)->handle($this->customer->fresh(), false, $admin))->toThrow(ValidationException::class);
});

test('someone with a booking cannot be erased until it is cancelled', function () {
    $project = projectWithUnits('A1');
    $lead = enquire(['mobile' => '98411 99999', 'project_id' => $project->id], $this->priya);
    book($lead, ['unit_id' => $project->units()->sole()->id]);

    expect(fn () => app(EraseCustomer::class)->handle($lead->customer, admin()))->toThrow(ValidationException::class, 'They have a booking')
        ->and($lead->customer->fresh()->erased_at)->toBeNull();
});

test('erasing needs the typed word and an admin', function () {
    Livewire::actingAs(admin())->test(Show::class, ['customer' => $this->customer])->set('eraseWord', 'erase')->call('erase')->assertHasErrors('eraseWord');
    expect($this->customer->fresh()->erased_at)->toBeNull();

    foreach ([$this->manager, $this->priya] as $user) {
        Livewire::actingAs($user)->test(Show::class, ['customer' => $this->customer])->assertDontSee('Erase personal data')->set('eraseWord', 'ERASE')->call('erase')->assertForbidden();
    }

    Livewire::actingAs(admin())->test(Show::class, ['customer' => $this->customer])->set('eraseWord', 'ERASE')->call('erase')->assertHasNoErrors()->assertSee('Personal data was erased');
    expect(Customer::find($this->customer->id)->erased_at)->not->toBeNull()->and(Lead::count())->toBe(1);
});

test('copies in messages, enquiries, imports and booking papers are erased too', function () {
    Storage::fake();
    Storage::fake(AddBookingDocument::DISK);
    connected(IntegrationKind::WhatsApp);
    $admin = admin();
    whatsAppFrom('919841122334', ['id' => 'wamid.HBgMOTE5ODQxMTIyMzM0', 'text' => ['body' => 'Zubaida here']], 'Zubaida');
    // One that never became a lead, with the number written another way.
    $waiting = InboundEvent::create(['integration_id' => Integration::of(IntegrationKind::Website)->id, 'external_id' => 'web-9', 'status' => EventStatus::Review, 'title' => 'Zubaida', 'payload' => ['mobile' => '+91 98411-22334'], 'received_at' => now()]);
    $stranger = InboundEvent::create(['integration_id' => Integration::of(IntegrationKind::Website)->id, 'external_id' => 'web-10', 'status' => EventStatus::Review, 'title' => 'Bala', 'payload' => ['mobile' => '98400 00001'], 'received_at' => now()]);
    $import = app(StartImport::class)->handle(ImportKind::Leads, workbook(['Sheet1' => [['Name', 'Mobile', 'Source', 'Budget to'], ['Zubaida Unique', '98411 22334', 'Walk-in', '45 L'], ['Bala', '98400 00002', 'Walk-in', '45 L']]]), $admin);
    app(CheckImport::class)->handle($import, $import->mapping, $admin);
    $importFile = $import->fresh()->path;

    $project = projectWithUnits('A1');
    $booking = book(enquire(['mobile' => '98411 22334', 'project_id' => $project->id], $this->priya), ['unit_id' => $project->units()->sole()->id]);
    $paper = app(AddBookingDocument::class)->handle($booking, option('document_type.pan'), UploadedFile::fake()->createWithContent('Zubaida PAN.pdf', '%PDF-1.4 test'), $admin);
    app(CancelBooking::class)->handle($booking, ['reason' => 'Zubaida changed plans', 'refund_amount' => 0], $this->manager);
    Storage::disk(AddBookingDocument::DISK)->assertExists($paper->path);

    app(EraseCustomer::class)->handle($this->customer->fresh(), $admin);

    Storage::disk(AddBookingDocument::DISK)->assertMissing([$paper->path, $importFile]);
    expect($waiting->fresh())->payload->toBeNull()->title->toBeNull()->status->toBe(EventStatus::Ignored)
        ->and($stranger->fresh())->payload->not->toBeNull()->status->toBe(EventStatus::Review)
        ->and(InboundEvent::whereNotNull('lead_id')->whereNotNull('payload')->count())->toBe(0)
        ->and(WhatsAppMessage::where('customer_id', $this->customer->id)->whereNotNull('body')->count())->toBe(0)
        ->and($import->rows()->count())->toBe(1)
        ->and(traces())->toBe([]);

    // The preview still opens, but cannot read the deleted file again.
    $this->actingAs($admin)->get(route('imports.show', $import))->assertOk();
    Livewire::test(ImportScreen::class, ['import' => $import])->call('rematch')->assertHasNoErrors();
});
