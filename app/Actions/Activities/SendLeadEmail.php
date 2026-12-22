<?php

namespace App\Actions\Activities;

use App\Actions\Leads\MarkContacted;
use App\Domain\Leads\LeadLock;
use App\Enums\ActivityType;
use App\Mail\LeadMessage;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class SendLeadEmail
{
    public function __construct(private readonly LogActivity $log, private readonly MarkContacted $markContacted) {}

    public function handle(Lead $lead, string $subject, string $message, User $actor): void
    {
        DB::transaction(function () use ($lead, $subject, $message, $actor) {
            $lead = LeadLock::open($lead);

            if (! $lead->customer->email) {
                throw ValidationException::withMessages(['subject' => 'This customer has no email yet. Add it under Details first.']);
            }

            Mail::to($lead->customer->email)->queue(new LeadMessage($subject, $message, $actor));

            $this->log->handle($lead, ActivityType::Email, 'Email sent', $actor, "{$subject}\n{$message}");
            $this->markContacted->handle($lead, $actor);
        });
    }
}
