<?php

namespace App\Actions\Matches;

use App\Actions\Activities\LogActivity;
use App\Domain\Matching\Outreach;
use App\Domain\WhatsApp\TemplateText;
use App\Enums\ActivityType;
use App\Enums\IntegrationKind;
use App\Integrations\Clients\WhatsAppApi;
use App\Integrations\Exceptions\MetaError;
use App\Mail\MatchMessage;
use App\Models\Integration;
use App\Models\ProjectMatch;
use App\Models\User;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Sends the message about a matching project now. It is written on the timeline only once it has gone. */
class DeliverMatchMessage
{
    public function __construct(private readonly Outreach $outreach, private readonly WhatsAppApi $whatsApp, private readonly TemplateText $templateText, private readonly LogActivity $log) {}

    /**
     * @param  'whatsapp'|'email'  $channel
     *
     * @throws MetaError
     */
    public function handle(ProjectMatch $match, string $channel, User $sender): void
    {
        $customer = $match->customer;

        if ($customer->do_not_contact_at) {
            throw new MetaError('The customer asked not to be contacted');
        }

        if ($channel === 'email') {
            Mail::to((string) $customer->email)->send(new MatchMessage($match, $sender));
            $this->log->handle($customer, ActivityType::Email, "Email sent about {$match->project->name}", $sender, $this->outreach->message($match, $sender));

            return;
        }

        $integration = Integration::enabled(IntegrationKind::WhatsApp) ?? throw new MetaError('Sending from the CRM is switched off');
        $template = $customer->whatsAppWindowOpen() ? null : $this->outreach->template($customer) ?? throw new MetaError('No template may be sent to this customer');
        $values = $template ? TemplateText::values($template, $this->templateText->forCustomer($customer, $match->project, $sender)) : [];
        $body = $template ? TemplateText::render($template, $values) : $this->outreach->message($match, $sender);
        $id = $template ? $this->whatsApp->sendTemplate($integration, $customer->primary_phone, $template, $values) : $this->whatsApp->sendText($integration, $customer->primary_phone, $body);

        DB::transaction(function () use ($match, $customer, $sender, $template, $id, $body) {
            WhatsAppMessage::create(['customer_id' => $customer->id, 'user_id' => $sender->id, 'whatsapp_template_id' => $template?->id, 'direction' => WhatsAppMessage::OUT, 'external_id' => $id, 'body' => $body, 'status' => 'sent']);
            $this->log->handle($customer, ActivityType::WhatsApp, "WhatsApp sent about {$match->project->name}", $sender, $body, $template?->label());
        });
    }
}
