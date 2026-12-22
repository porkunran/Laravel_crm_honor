<?php

use App\Actions\Integrations\PollMailbox;
use App\Actions\Integrations\SaveSenderRule;
use App\Enums\EventStatus;
use App\Enums\IntegrationKind;
use App\Integrations\Contracts\Mailbox;
use App\Integrations\Mail\IncomingMail;
use App\Models\InboundEvent;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\Project;

/** @param  list<IncomingMail>  $mails */
function mailboxWith(array $mails, ?Throwable $failure = null): void
{
    app()->instance(Mailbox::class, new class($mails, $failure) implements Mailbox
    {
        public function __construct(private array $mails, private ?Throwable $failure) {}

        public function eachUnread(Integration $integration, Closure $keep): void
        {
            throw_if($this->failure !== null, $this->failure);
            array_walk($this->mails, fn (IncomingMail $mail) => $keep($mail));
        }

        public function check(Integration $integration): void {}
    });
}

test('each portal email becomes a lead', function (string $sample, string $source, string $name, string $phone, ?int $budget) {
    connected(IntegrationKind::PortalEmail);
    $project = Project::factory()->create(['name' => 'Skyline OMR']);
    mailboxWith([sampleMail($sample)]);
    app(PollMailbox::class)->handle();

    $lead = Lead::with(['customer', 'source', 'requirement'])->sole();
    expect($lead->source->system_key)->toBe($source)->and($lead->customer->name)->toBe($name)->and($lead->customer->primary_phone)->toBe($phone)
        ->and($lead->project_id)->toBe($project->id)->and($lead->form_name)->toContain('Skyline OMR')->and($lead->requirement?->budget_max)->toBe($budget);
})->with([
    ['99acres', '99acres', 'Karthik Raman', '+919840055555', 6_000_000],
    ['magicbricks', 'magicbricks', 'Nisha Prakash', '+919840066666', null],
    ['housing', 'housing', 'Arun Selvam', '+919840077777', 5_000_000],
]);

test('an unknown sender is ignored, a changed layout goes to review, a repeated email counts once', function () {
    connected(IntegrationKind::PortalEmail);
    mailboxWith([sampleMail('newsletter'), sampleMail('99acres-new-layout'), sampleMail('99acres'), sampleMail('99acres')]);
    app(PollMailbox::class)->handle();

    expect(Lead::count())->toBe(1)->and(InboundEvent::orderBy('id')->pluck('status')->all())->toBe([EventStatus::Ignored, EventStatus::Review, EventStatus::Processed]);
});

test('a look-alike sender address is not read as a portal', function () {
    connected(IntegrationKind::PortalEmail);
    $real = sampleMail('99acres');
    mailboxWith([new IncomingMail('x', 'leads@fake99acres.com', $real->subject, $real->text, '', $real->sentAt), new IncomingMail('y', 'leads@99acres.com.evil.net', $real->subject, $real->text, '', $real->sentAt)]);
    app(PollMailbox::class)->handle();

    expect(Lead::count())->toBe(0)->and(InboundEvent::where('status', EventStatus::Ignored)->count())->toBe(2);
});

test('an added sender is read with the chosen parser', function () {
    $integration = connected(IntegrationKind::PortalEmail);
    app(SaveSenderRule::class)->handle($integration, '*@Example.net', 'housing', admin());
    mailboxWith([sampleMail('newsletter')]);
    app(PollMailbox::class)->handle();

    expect(Lead::sole()->source->system_key)->toBe('housing');
});

test('one failed check is quiet; ten minutes of them alert the admins once, and it clears by itself', function () {
    $integration = connected(IntegrationKind::PortalEmail);
    $admin = admin();
    $integration->update(['last_checked_at' => now()]);
    mailboxWith([], new RuntimeException('connection refused'));
    app(PollMailbox::class)->handle();
    expect($integration->fresh()->last_error)->toBeNull();

    $this->travel(11)->minutes();
    app(PollMailbox::class)->handle();
    app(PollMailbox::class)->handle();
    expect($integration->fresh()->hasProblem())->toBeTrue()->and($admin->notifications()->count())->toBe(1);

    mailboxWith([]);
    app(PollMailbox::class)->handle();
    expect($integration->fresh()->hasProblem())->toBeFalse();
});

test('a switched-off inbox is not opened', function () {
    mailboxWith([sampleMail('99acres')]);
    app(PollMailbox::class)->handle();
    expect(InboundEvent::count())->toBe(0);
});
