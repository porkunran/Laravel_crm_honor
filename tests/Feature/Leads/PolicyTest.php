<?php

use App\Actions\Activities\AddNote;
use App\Actions\Leads\SaveLeadFilter;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadSource;
use App\Models\LeadStatusChange;
use App\Models\Project;

beforeEach(function () {
    [$this->manager, $this->owner] = managerWithExecutive();
    $this->colleague = executive();
    $this->otherManager = manager();
    $this->admin = admin();
    $this->lead = Lead::factory()->ownedBy($this->owner)->create();
});

test('owners, their manager and admins work a lead; others do not see it', function () {
    foreach ([$this->owner, $this->manager, $this->admin] as $person) {
        expect($person->can('view', $this->lead))->toBeTrue()->and($person->can('update', $this->lead))->toBeTrue()
            ->and($person->can('view', $this->lead->customer))->toBeTrue()->and($person->can('update', $this->lead->customer))->toBeTrue()
            ->and($person->can('update', $this->lead->nextFollowUp))->toBeTrue()->and($person->can('update', $this->lead->requirement))->toBeTrue()
            ->and(Lead::query()->visibleTo($person)->count())->toBe(1);
    }

    foreach ([$this->colleague, $this->otherManager] as $person) {
        expect($person->can('view', $this->lead))->toBeFalse()->and($person->can('update', $this->lead))->toBeFalse()
            ->and($person->can('view', $this->lead->customer))->toBeFalse()->and($person->can('update', $this->lead->customer))->toBeFalse()
            ->and($person->can('view', $this->lead->nextFollowUp))->toBeFalse()->and($person->can('update', $this->lead->nextFollowUp))->toBeFalse()
            ->and($person->can('view', $this->lead->requirement))->toBeFalse()->and($person->can('update', $this->lead->requirement))->toBeFalse()
            ->and(Lead::query()->visibleTo($person)->count())->toBe(0);
    }
});

test('working one lead of a customer opens all their history, read-only', function () {
    $second = Lead::factory()->ownedBy($this->colleague)->create(['customer_id' => $this->lead->customer_id]);

    expect($this->colleague->can('view', $this->lead))->toBeTrue()->and($this->colleague->can('update', $this->lead))->toBeFalse()
        ->and($this->colleague->can('update', $second))->toBeTrue()
        ->and(Lead::query()->visibleTo($this->colleague)->pluck('id')->all())->toBe([$second->id]);
});

test('only managers and admins reassign, and only what they manage', function () {
    expect($this->manager->can('assign', $this->lead))->toBeTrue()->and($this->admin->can('assign', $this->lead))->toBeTrue()
        ->and($this->owner->can('assign', $this->lead))->toBeFalse()->and($this->otherManager->can('assign', $this->lead))->toBeFalse();
});

test('leads without an owner are seen by managers, not executives', function () {
    $lead = Lead::factory()->ownedBy(null)->create();

    expect($this->otherManager->can('update', $lead))->toBeTrue()->and($this->colleague->can('view', $lead))->toBeFalse();
});

test('history and records of a lead can never be changed or deleted', function () {
    $note = app(AddNote::class)->handle($this->lead, 'Hello', $this->owner);
    $change = LeadStatusChange::create(['lead_id' => $this->lead->id, 'to_stage_id' => $this->lead->stage_id]);
    $assignment = LeadAssignment::create(['lead_id' => $this->lead->id, 'rule' => 'by_hand']);
    $booking = Booking::create(['lead_id' => $this->lead->id, 'customer_id' => $this->lead->customer_id, 'project_id' => $this->lead->project_id, 'booked_by' => $this->owner->id, 'unit_label' => 'A1', 'agreement_value' => 1, 'booking_amount' => 1, 'booked_on' => today()]);

    expect($this->owner->can('update', $booking))->toBeTrue()->and($this->colleague->can('view', $booking))->toBeFalse()->and($this->admin->can('delete', $booking))->toBeFalse();

    foreach ([$note, $change, $assignment] as $record) {
        expect($this->owner->can('view', $record))->toBeTrue()->and($this->colleague->can('view', $record))->toBeFalse()
            ->and($this->admin->can('update', $record))->toBeFalse()->and($this->admin->can('delete', $record))->toBeFalse();
    }

    expect($this->admin->can('delete', $this->lead))->toBeFalse()->and($this->admin->can('delete', $this->lead->customer))->toBeFalse()->and($this->admin->can('delete', $this->lead->nextFollowUp))->toBeFalse();
});

test('everyone sees projects and sources; admins change them', function () {
    foreach ([[Project::class, $this->lead->project], [LeadSource::class, source()]] as [$class, $record]) {
        expect($this->owner->can('viewAny', $class))->toBeTrue()->and($this->owner->can('create', $class))->toBeFalse()->and($this->manager->can('update', $record))->toBeFalse()
            ->and($this->admin->can('create', $class))->toBeTrue()->and($this->admin->can('update', $record))->toBeTrue();
    }
    expect($this->owner->can('view', $this->lead->project))->toBeTrue()->and($this->owner->can('create', Lead::class))->toBeTrue()->and($this->owner->can('viewAny', Customer::class))->toBeTrue();
});

test('saved filters are personal', function () {
    $filter = app(SaveLeadFilter::class)->handle($this->owner, ' Hot ', ['priority' => 'high']);
    app(SaveLeadFilter::class)->handle($this->owner, 'Hot', ['priority' => '']);

    expect($filter->fresh()->filters)->toBe(['priority' => ''])->and($this->owner->can('delete', $filter))->toBeTrue()->and($this->admin->can('update', $filter))->toBeFalse()->and($this->admin->can('delete', $filter))->toBeFalse();
});
