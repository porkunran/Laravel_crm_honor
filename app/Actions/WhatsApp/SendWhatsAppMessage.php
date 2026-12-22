<?php

namespace App\Actions\WhatsApp;

use App\Actions\Activities\LogActivity;
use App\Actions\Customers\RecordConsent;
use App\Actions\Leads\MarkContacted;
use App\Domain\Leads\LeadLock;
use App\Domain\WhatsApp\TemplateText;
use App\Enums\ActivityType;
use App\Enums\IntegrationKind;
use App\Integrations\Clients\WhatsAppApi;
use App\Integrations\Exceptions\MetaError;
use App\Models\Consent;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends a customer a WhatsApp message from the CRM: free text within 24 hours of their last message,
 * otherwise an approved template to someone who agreed. WhatsApp is called first, so the timeline only says "sent" when it was.
 */
class SendWhatsAppMessage
{
    public function __construct(private readonly WhatsAppApi $whatsApp, private readonly TemplateText $templateText, private readonly RecordConsent $consent, private readonly LogActivity $log, private readonly MarkContacted $markContacted) {}

    /** @param  bool  $agreed  the executive says the customer agreed to WhatsApp messages */
    public function handle(Lead $lead, ?WhatsAppTemplate $template, ?string $text, User $actor, bool $agreed = false): WhatsAppMessage
    {
        $customer = $lead->customer;
        $integration = Integration::enabled(IntegrationKind::WhatsApp) ?? $this->refuse('Sending from the CRM is switched off. Use "Open WhatsApp" instead.');

        if (! $lead->isOpen()) {
            $this->refuse('This lead is closed. Add a new enquiry for this customer instead.');
        }

        if ($customer->do_not_contact_at) {
            $this->refuse('This customer asked not to be contacted');
        }

        if ($template === null && ! $customer->whatsAppWindowOpen()) {
            $this->refuse('It is more than 24 hours since they wrote, so WhatsApp only allows a template. Choose one.');
        }

        if ($template && ! $template->isReady()) {
            $this->refuse('This template is not ready to use. Ask an admin to check it under Integrations.');
        }

        if ($template && ! $agreed && ! $customer->agreedToWhatsApp()) {
            $this->refuse('Ask the customer first, then tick that they agreed', 'agreed');
        }

        $values = $template ? TemplateText::values($template, $this->templateText->forLead($lead, $actor)) : [];
        $body = $template ? TemplateText::render($template, $values) : trim((string) $text);

        try {
            $id = $template ? $this->whatsApp->sendTemplate($integration, $customer->primary_phone, $template, $values) : $this->whatsApp->sendText($integration, $customer->primary_phone, $body);
        } catch (MetaError $exception) {
            $this->refuse("Not sent. {$exception->getMessage()}");
        }

        return DB::transaction(function () use ($lead, $customer, $template, $id, $body, $actor, $agreed) {
            if ($agreed) {
                $this->consent->handle($customer, Consent::WHATSAPP, "Told {$actor->name}", $actor);
            }

            $message = WhatsAppMessage::create(['customer_id' => $customer->id, 'lead_id' => $lead->id, 'user_id' => $actor->id, 'whatsapp_template_id' => $template?->id, 'direction' => WhatsAppMessage::OUT, 'external_id' => $id, 'body' => $body, 'status' => 'sent']);
            $this->log->handle($lead, ActivityType::WhatsApp, 'WhatsApp sent', $actor, $body, $template?->label());
            $this->markContacted->handle(LeadLock::open($lead), $actor);

            return $message;
        });
    }

    private function refuse(string $why, string $field = 'message'): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }
}
