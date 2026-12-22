<?php

use App\Actions\Leads\AssignLead;
use App\Enums\AlertKind;
use App\Enums\AssignmentRule;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Notifications\LeadAlert;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

test('the owner of the customer comes first, then the project team, then round-robin', function () {
    [$owner, $member, $other] = [executive(), executive(), executive()];
    $project = Project::factory()->create();
    $project->team()->attach($member);
    Customer::factory()->create(['primary_phone' => '+919840011111', 'owner_id' => $owner->id]);

    $known = enquire(['mobile' => '9840011111', 'project_id' => $project->id]);
    $team = enquire(['mobile' => '9840022222', 'project_id' => $project->id]);
    $turn = enquire(['mobile' => '9840033333']);

    expect($known->owner_id)->toBe($owner->id)->and($known->assignments()->sole()->rule)->toBe(AssignmentRule::CustomerOwner)
        ->and($team->owner_id)->toBe($member->id)->and($team->assignments()->sole()->rule)->toBe(AssignmentRule::ProjectTeam)
        ->and($turn->owner_id)->toBe($other->id)->and($turn->assignments()->sole()->rule)->toBe(AssignmentRule::RoundRobin);
});

test('round-robin shares leads evenly and skips people who are away or gone', function () {
    $first = executive();
    $second = executive();
    User::factory()->executive()->create(['takes_new_leads' => false]);
    User::factory()->executive()->inactive()->create();

    $owners = collect(range(1, 4))->map(function (int $number) {
        $this->travel(1)->minutes();

        return enquire(['mobile' => "984001000{$number}"])->owner_id;
    });

    expect($owners->all())->toBe([$first->id, $second->id, $first->id, $second->id]);
});

test('a customer whose owner left goes to someone who is here', function () {
    $here = executive();
    Customer::factory()->create(['primary_phone' => '+919840012345', 'owner_id' => User::factory()->executive()->inactive()->create()->id]);

    expect(enquire()->owner_id)->toBe($here->id);
});

test('with nobody available the lead is kept without an owner and managers are told', function () {
    Notification::fake();
    $manager = manager();
    $lead = enquire();

    expect($lead->owner_id)->toBeNull()->and($lead->nextFollowUp->assigned_to)->toBeNull();
    Notification::assertSentTo($manager, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::Unassigned);
});

test('reassigning moves the follow-up, records who did it and tells the new owner', function () {
    [$manager, $from] = managerWithExecutive();
    $to = executive();
    $lead = Lead::factory()->ownedBy($from)->create();
    Notification::fake();

    app(AssignLead::class)->handle($lead, $to, $manager);

    expect($lead->fresh()->owner_id)->toBe($to->id)->and($lead->nextFollowUp()->first()->assigned_to)->toBe($to->id)
        ->and($lead->customer->fresh()->owner_id)->toBe($to->id)
        ->and($lead->assignments()->sole()->only('from_user_id', 'to_user_id', 'assigned_by'))->toBe(['from_user_id' => $from->id, 'to_user_id' => $to->id, 'assigned_by' => $manager->id]);
    Notification::assertSentTo($to, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::Reassigned);

    expect(fn () => app(AssignLead::class)->handle($lead, User::factory()->executive()->inactive()->create(), $manager))->toThrow(ValidationException::class);
});
