<?php

namespace App\Actions\Matches;

use App\Actions\Activities\LogActivity;
use App\Domain\Matching\Outreach;
use App\Enums\ActivityType;
use App\Integrations\Exceptions\MetaError;
use App\Jobs\SendMatchMessage;
use App\Models\ProjectMatch;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * One tap: tells the customer about the project and marks the match as contacted, with a reminder if they don't reply.
 * WhatsApp goes out from the CRM when that is allowed; otherwise it opens with the text ready.
 */
class SendMatchDetails
{
    public function __construct(private readonly UpdateMatch $update, private readonly DeliverMatchMessage $deliver, private readonly Outreach $outreach, private readonly LogActivity $log) {}

    /**
     * @param  'whatsapp'|'email'  $channel
     * @return string|null the link that opens WhatsApp, when the person has to press Send there
     */
    public function handle(ProjectMatch $match, string $channel, User $actor): ?string
    {
        $customer = $match->customer;

        if ($customer->do_not_contact_at) {
            $this->refuse("{$customer->name} asked not to be contacted");
        }

        if ($channel === 'email' && ! $customer->email) {
            $this->refuse("{$customer->name} has no email yet. Send a WhatsApp or call them.");
        }

        $match = $this->update->contacted($match, $actor, log: false);

        if ($channel === 'email') {
            SendMatchMessage::dispatch($match, 'email', $actor);

            return null;
        }

        if ($this->outreach->sendsWhatsApp($customer)) {
            try {
                $this->deliver->handle($match, 'whatsapp', $actor);
            } catch (MetaError $exception) {
                $this->update->notSent($match);
                $this->refuse("Not sent. {$exception->getMessage()}");
            }

            return null;
        }

        $message = $this->outreach->message($match, $actor);
        $this->log->handle($customer, ActivityType::WhatsApp, "WhatsApp opened about {$match->project->name}", $actor, $message);

        return 'https://wa.me/'.ltrim($customer->primary_phone, '+').'?text='.rawurlencode($message);
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['match' => $why]);
    }
}
