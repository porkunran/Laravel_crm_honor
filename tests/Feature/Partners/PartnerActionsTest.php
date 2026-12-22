<?php

use App\Actions\Leads\AddLeadToAnotherProject;
use App\Actions\Leads\CloseLead;
use App\Actions\Matches\UpdateMatch;
use App\Actions\Partners\ApproveCommission;
use App\Actions\Partners\ClaimLeadForPartner;
use App\Actions\Partners\DecidePartnerClaim;
use App\Actions\Partners\PayCommission;
use App\Actions\Partners\SavePartner;
use App\Actions\Partners\SavePartnerRate;
use App\Enums\AlertKind;
use App\Enums\ClaimStatus;
use App\Enums\CommissionStatus;
use App\Enums\CommissionType;
use App\Enums\MatchStatus;
use App\Enums\SystemStage;
use App\Models\ChannelPartner;
use App\Models\Lead;
use App\Models\PartnerClaim;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Notifications\LeadAlert;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->ravi = ChannelPartner::factory()->create(['name' => 'Ravi Realty']);
    $this->sri = ChannelPartner::factory()->create(['name' => 'Sri Homes']);
    $this->claim = fn (Lead $lead, ChannelPartner $partner, $actor = null) => app(ClaimLeadForPartner::class)->handle($lead, $partner, $actor ?? $this->priya);
    $this->lost = fn (Lead $lead) => app(CloseLead::class)->handle($lead, SystemStage::Lost, ['reason_id' => option('lost_reason.location')->id], $this->priya);
});

test('a broker is added to the register with a clean number', function () {
    $partner = app(SavePartner::class)->handle(null, ['name' => 'Anand', 'mobile' => '98410 22222', 'firm' => '', 'email' => 'A@B.COM']);
    expect($partner->only('phone', 'firm', 'email', 'is_active'))->toBe(['phone' => '+919841022222', 'firm' => null, 'email' => 'a@b.com', 'is_active' => true]);
});

test('a new lead from a broker is credited; a second broker is refused until it closes', function () {
    $lead = enquire(['source_id' => source('channel_partner')->id, 'channel_partner_id' => $this->ravi->id], $this->priya);
    expect($lead->channel_partner_id)->toBe($this->ravi->id)->and($lead->fresh()->partner_registered_at)->not->toBeNull();

    // The enquiry itself is never lost, only the second broker's claim.
    $project = Project::factory()->create();
    $second = enquire(['project_id' => $project->id, 'channel_partner_id' => $this->sri->id], $this->priya);
    expect($second->channel_partner_id)->toBeNull()->and(PartnerClaim::latest('id')->first()->only('status', 'reason'))->toBe(['status' => ClaimStatus::Refused, 'reason' => 'Ravi Realty already has credit for this customer, until that lead closes']);

    ($this->lost)($lead);
    ($this->lost)($second);
    expect(enquire(['channel_partner_id' => $this->sri->id], $this->priya)->channel_partner_id)->toBe($this->sri->id);
});

test('a claim on a customer we already had waits for the manager', function (bool $accept) {
    Notification::fake();
    enquire([], $this->priya);
    $lead = enquire(['channel_partner_id' => $this->ravi->id], $this->priya);
    $claim = PartnerClaim::sole();

    expect($claim->status)->toBe(ClaimStatus::Pending)->and($lead->fresh()->channel_partner_id)->toBeNull()->and(Lead::count())->toBe(1);
    $managers = $lead->owner?->team ? $this->manager : null;
    expect($this->priya->can('update', $claim))->toBeFalse();
    expect(fn () => ($this->claim)($lead, $this->sri))->toThrow(ValidationException::class, 'already deciding');

    app(DecidePartnerClaim::class)->handle($claim, $accept, $this->manager);
    expect($lead->fresh()->channel_partner_id)->toBe($accept ? $this->ravi->id : null);
    expect(fn () => app(DecidePartnerClaim::class)->handle($claim, true, $this->manager))->toThrow(ValidationException::class, 'already been decided');

    if ($managers) {
        Notification::assertSentTo($managers, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::PartnerClaim);
    }
})->with([true, false]);

test('a manager credits an existing lead at once; an inactive broker gets nothing', function () {
    $lead = Lead::factory()->ownedBy($this->priya)->create();
    expect(($this->claim)($lead, $this->ravi, $this->manager)->status)->toBe(ClaimStatus::Accepted);
    expect(fn () => ($this->claim)($lead, $this->ravi, $this->manager))->toThrow(ValidationException::class, 'already has credit');

    $this->sri->update(['is_active' => false]);
    expect(fn () => ($this->claim)($lead, $this->sri, $this->manager))->toThrow(ValidationException::class, 'inactive');
});

test('the broker keeps the credit when the customer looks at another project', function () {
    $lead = enquire(['channel_partner_id' => $this->ravi->id], $this->priya);
    expect(app(AddLeadToAnotherProject::class)->handle($lead, Project::factory()->create(), $this->priya)->fresh()->channel_partner_id)->toBe($this->ravi->id);
});

test('commission uses the broker\'s own rate, then the project\'s, and is approved before it is paid', function (?string $own, int $expected) {
    $lead = enquire(['channel_partner_id' => $this->ravi->id, 'project_id' => Project::factory()->create(['commission_type' => 'percent', 'commission_value' => 1.5])->id], $this->priya);

    if ($own) {
        app(SavePartnerRate::class)->handle($this->ravi, $lead->project, CommissionType::from($own), 50_000, admin());
    }

    $commission = book($lead, ['unit_label' => 'A1'], $this->priya)->commission;
    expect($commission->amount)->toBe($expected);

    expect(fn () => app(PayCommission::class)->handle($commission, today()->toDateString(), 'NEFT 1'))->toThrow(ValidationException::class, 'Approve');
    app(ApproveCommission::class)->handle($commission, $expected, admin());
    expect(fn () => app(ApproveCommission::class)->handle($commission, $expected, admin()))->toThrow(ValidationException::class, 'already approved');
    app(PayCommission::class)->handle($commission, today()->toDateString(), 'NEFT 1');
    expect($commission->fresh()->only('status', 'payment_reference'))->toBe(['status' => CommissionStatus::Paid, 'payment_reference' => 'NEFT 1']);
})->with([[null, 60_000], ['fixed', 50_000]]);

test('a lead without a broker creates no commission, and an unset rate waits for an amount', function () {
    expect(book(Lead::factory()->ownedBy($this->priya)->create(), ['unit_label' => 'A1'])->commission)->toBeNull();

    $commission = book(enquire(['channel_partner_id' => $this->ravi->id, 'project_id' => Project::factory()->create()->id], $this->priya), ['unit_label' => 'A2'], $this->priya)->commission;
    expect($commission->amount)->toBe(0);
    expect(fn () => app(ApproveCommission::class)->handle($commission, 0, admin()))->toThrow(ValidationException::class);
    expect($this->manager->can('update', $commission))->toBeFalse()->and($this->priya->can('viewAny', ChannelPartner::class))->toBeFalse()->and($this->manager->can('create', ChannelPartner::class))->toBeTrue()->and($this->manager->can('setRates', $this->ravi))->toBeFalse();
});

test('a match is contacted, dismissed or turned into a linked lead', function () {
    $lead = Lead::factory()->ownedBy($this->priya)->create();
    $project = projectWithUnits('A1');
    $match = fn () => ProjectMatch::create(['requirement_id' => $lead->requirement->replicate()->fill([])->save() ? $lead->customer->requirements()->latest('id')->value('id') : 0, 'customer_id' => $lead->customer_id, 'project_id' => $project->id, 'unit_configuration_id' => $project->configurations()->value('id'), 'score' => 82, 'criteria' => ['budget' => 'yes']]);
    $update = app(UpdateMatch::class);

    $first = $match();
    $update->contacted($first, $this->priya);
    expect($first->fresh()->status)->toBe(MatchStatus::Contacted);
    expect($update->dismiss($first, option('dismiss_reason.poor_fit'), $this->priya)->status)->toBe(MatchStatus::Dismissed);
    expect(fn () => $update->contacted($first, $this->priya))->toThrow(ValidationException::class, 'already dismissed');

    $second = $match();
    $new = $update->convert($second, $this->priya);
    expect($new->project_id)->toBe($project->id)->and($second->fresh()->converted_lead_id)->toBe($new->id)
        ->and($this->priya->can('update', $second))->toBeTrue()->and(executive()->can('update', $second))->toBeFalse();
});
