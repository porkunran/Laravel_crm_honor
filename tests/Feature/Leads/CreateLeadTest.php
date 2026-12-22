<?php

use App\Actions\Leads\AddLeadToAnotherProject;
use App\Enums\AlertKind;
use App\Enums\FollowUpType;
use App\Enums\SystemStage;
use App\Events\LeadCreated;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Project;
use App\Models\User;
use App\Notifications\LeadAlert;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-21 11:00')));

test('an enquiry becomes a customer, a requirement and a lead with an owner and a next action', function () {
    Event::fake([LeadCreated::class]);
    $priya = executive();
    $lead = enquire(['bhk' => 2, 'message' => 'Wants an east-facing flat']);

    expect($lead->customer->primary_phone)->toBe('+919840012345')
        ->and($lead->customer->owner_id)->toBe($priya->id)
        ->and($lead->owner_id)->toBe($priya->id)
        ->and($lead->stage->system_meaning)->toBe(SystemStage::New)
        ->and($lead->requirement->budget_max)->toBe(4_500_000)
        ->and($lead->nextFollowUp->due_at->format('H:i'))->toBe('11:15')
        ->and($lead->nextFollowUp->assigned_to)->toBe($priya->id)
        ->and($lead->first_response_due_at->format('H:i'))->toBe('11:15')
        ->and($lead->statusHistory()->count())->toBe(1)
        ->and(timelineOf($lead))->toBe(['Enquiry: Walk-in', "Assigned to {$priya->name}", 'Next: First call']);
    Event::assertDispatched(LeadCreated::class);
});

test('the same mobile typed another way is the same customer', function () {
    executive();
    $first = enquire(['project_id' => Project::factory()->create()->id]);
    $second = enquire(['mobile' => '+91-98400-12345', 'name' => 'P Kumar', 'project_id' => Project::factory()->create()->id]);

    expect(Customer::count())->toBe(1)->and($second->customer_id)->toBe($first->customer_id)
        ->and($second->previous_lead_id)->toBe($first->id)->and($second->customer->name)->toBe('Prem Kumar');
});

test('a repeat enquiry for the same project joins the open lead', function () {
    $priya = executive();
    $first = enquire();
    Notification::fake();
    $again = enquire(['source_id' => source('99acres')->id, 'message' => 'Still looking']);

    expect($again->id)->toBe($first->id)->and($again->wasRecentlyCreated)->toBeFalse()->and(Lead::count())->toBe(1)
        ->and(timelineOf($first))->toContain('Enquired again: 99acres');
    Notification::assertSentTo($priya, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::ReEnquiry);
});

test('a closed customer who comes back gets a new linked lead with their old owner', function () {
    $owner = executive();
    executive();
    $old = Lead::factory()->ownedBy($owner)->lost()->create(['customer_id' => Customer::factory()->create(['primary_phone' => '+919840012345'])->id]);

    $lead = enquire();

    expect($lead->id)->not->toBe($old->id)->and($lead->previous_lead_id)->toBe($old->id)->and($lead->owner_id)->toBe($owner->id)
        ->and($lead->activities()->where('chip', 'Returning')->exists())->toBeTrue();
});

test('the database refuses a second open lead for the same customer and project', function () {
    $lead = Lead::factory()->create();
    Lead::factory()->create(['customer_id' => $lead->customer_id, 'project_id' => $lead->project_id]);
})->throws(UniqueConstraintViolationException::class);

test('a bad number or an opted-out customer is refused with a reason', function () {
    executive();
    expect(fn () => enquire(['mobile' => '12']))->toThrow(ValidationException::class, 'Enter a 10-digit mobile number');

    Customer::factory()->create(['primary_phone' => '+919840012345', 'do_not_contact_at' => now()]);
    expect(fn () => enquire())->toThrow(ValidationException::class, 'asked not to be contacted');
});

test('automatic sources can bring a foreign number and no budget', function () {
    executive();
    $lead = enquire(['mobile' => '+971 50 123 4567', 'budget_max' => null]);

    expect($lead->customer->primary_phone)->toBe('+971501234567')->and($lead->nextFollowUp->type)->toBe(FollowUpType::Call);
});

test('the first-response clock runs only from 9 am to 8 pm', function (string $received, string $due) {
    executive();
    $this->travelTo(CarbonImmutable::parse($received));

    expect(enquire()->first_response_due_at->format('Y-m-d H:i'))->toBe($due);
})->with([
    'working hours' => ['2026-12-21 11:00', '2026-12-21 11:15'],
    'five minutes before closing' => ['2026-12-21 19:55', '2026-12-22 09:10'],
    'at night' => ['2026-12-21 22:30', '2026-12-22 09:15'],
    'before opening' => ['2026-12-21 06:00', '2026-12-21 09:15'],
    'Saturday night, as Sunday is a working day' => ['2026-12-26 21:00', '2026-12-27 09:15'],
]);

test('add to another project copies the requirement and keeps the owner', function () {
    $priya = executive();
    $lead = enquire(['bhk' => 3, 'project_id' => Project::factory()->create()->id]);
    $other = Project::factory()->create(['name' => 'Porur Greens']);

    $second = app(AddLeadToAnotherProject::class)->handle($lead, $other, $priya);

    expect($second->project_id)->toBe($other->id)->and($second->previous_lead_id)->toBe($lead->id)->and($second->owner_id)->toBe($priya->id)
        ->and($second->requirement_id)->not->toBe($lead->requirement_id)->and($second->requirement->bhk)->toBe(3)
        ->and($second->nextFollowUp)->not->toBeNull()->and($lead->fresh()->isOpen())->toBeTrue()
        ->and(timelineOf($second)[0])->toBe('Also interested in Porur Greens');

    expect(fn () => app(AddLeadToAnotherProject::class)->handle($lead, $other, $priya))->toThrow(ValidationException::class, 'already has an open lead');
});

test('the twelve lead sources are seeded once', function () {
    $this->seed();

    expect(LeadSource::count())->toBe(12)->and(User::count())->toBe(0);
});
