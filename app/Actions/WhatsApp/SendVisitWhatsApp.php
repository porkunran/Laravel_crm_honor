<?php

namespace App\Actions\WhatsApp;

use App\Actions\Activities\LogActivity;
use App\Domain\WhatsApp\TemplateText;
use App\Enums\ActivityType;
use App\Enums\IntegrationKind;
use App\Enums\TemplatePurpose;
use App\Enums\VisitStatus;
use App\Integrations\Clients\WhatsAppApi;
use App\Integrations\Exceptions\MetaError;
use App\Models\Integration;
use App\Models\SiteVisit;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Facades\DB;

/** The site visit reminder on WhatsApp, for customers who agreed to it. */
class SendVisitWhatsApp
{
    public function __construct(private readonly WhatsAppApi $whatsApp, private readonly TemplateText $templateText, private readonly LogActivity $log) {}

    public static function isPossibleFor(SiteVisit $visit): bool
    {
        return $visit->customer->do_not_contact_at === null && Integration::enabled(IntegrationKind::WhatsApp) && WhatsAppTemplate::readyFor(TemplatePurpose::VisitReminder) && $visit->customer->agreedToWhatsApp();
    }

    /** @throws MetaError */
    public function handle(SiteVisit $visit): void
    {
        $integration = Integration::enabled(IntegrationKind::WhatsApp);
        $template = WhatsAppTemplate::readyFor(TemplatePurpose::VisitReminder);

        if (! $integration || ! $template || $visit->status !== VisitStatus::Scheduled || $visit->scheduled_at->isPast()) {
            return;
        }

        $values = TemplateText::values($template, $this->templateText->forVisit($visit));
        $id = $this->whatsApp->sendTemplate($integration, $visit->customer->primary_phone, $template, $values);

        DB::transaction(function () use ($visit, $template, $values, $id) {
            $body = TemplateText::render($template, $values);
            WhatsAppMessage::create(['customer_id' => $visit->customer_id, 'lead_id' => $visit->lead_id, 'user_id' => $visit->assigned_to, 'whatsapp_template_id' => $template->id, 'direction' => WhatsAppMessage::OUT, 'external_id' => $id, 'body' => $body, 'status' => 'sent']);
            $this->log->handle($visit->lead, ActivityType::WhatsApp, 'Visit reminder sent on WhatsApp', null, $body);
        });
    }
}
