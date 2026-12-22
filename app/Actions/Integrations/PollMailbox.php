<?php

namespace App\Actions\Integrations;

use App\Enums\IntegrationKind;
use App\Integrations\Contracts\Mailbox;
use App\Integrations\Mail\IncomingMail;
use App\Models\Integration;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Runs every minute: keeps each unread email from the leads mailbox as an event. */
class PollMailbox
{
    /** One failed minute is normal for a mail server; longer means someone has to look. */
    private const PATIENCE_MINUTES = 10;

    public function __construct(private readonly Mailbox $mailbox, private readonly ReceiveInboundEvent $receive, private readonly RecordIntegrationProblem $problems) {}

    public function handle(): void
    {
        $integration = Integration::enabled(IntegrationKind::PortalEmail);

        if (! $integration) {
            return;
        }

        try {
            $this->mailbox->eachUnread($integration, function (IncomingMail $mail) use ($integration): void {
                $this->receive->handle($integration, $mail->id, $mail->payload(), $mail->sentAt, $mail->subject);
            });
        } catch (Throwable $exception) {
            Log::warning('Leads mailbox not read: '.$exception->getMessage());

            if ($integration->last_checked_at === null || $integration->last_checked_at->lt(now()->subMinutes(self::PATIENCE_MINUTES))) {
                $this->problems->handle($integration, TestConnection::MAILBOX_PROBLEM);
            }

            return;
        }

        $integration->update(['last_checked_at' => now()]);
        $this->problems->clear($integration);
    }
}
