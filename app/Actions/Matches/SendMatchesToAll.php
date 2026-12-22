<?php

namespace App\Actions\Matches;

use App\Domain\Matching\Outreach;
use App\Enums\MatchStatus;
use App\Jobs\SendMatchMessage;
use App\Models\ProjectMatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Tells every waiting customer about the project: by WhatsApp to those who agreed to it, by email to the others.
 * Whoever can get neither stays on the list, to be messaged one by one.
 */
class SendMatchesToAll
{
    public function __construct(private readonly UpdateMatch $update, private readonly Outreach $outreach) {}

    /**
     * @param  Collection<int, ProjectMatch>  $matches  one per customer, that this person may work on
     * @return array{sent: int, left: int}
     */
    public function handle(Collection $matches, User $actor): array
    {
        $sent = 0;

        foreach ($matches as $match) {
            $customer = $match->customer;

            if ($match->status !== MatchStatus::New || $customer->do_not_contact_at) {
                continue;
            }

            $channel = $this->outreach->sendsWhatsApp($customer) ? 'whatsapp' : ($customer->email ? 'email' : null);

            if ($channel === null) {
                continue;
            }

            try {
                SendMatchMessage::dispatch($this->update->contacted($match, $actor, log: false), $channel, $actor);
                $sent++;
            } catch (ValidationException) {
                // Someone dealt with this one in the meantime.
            }
        }

        return ['sent' => $sent, 'left' => $matches->count() - $sent];
    }
}
