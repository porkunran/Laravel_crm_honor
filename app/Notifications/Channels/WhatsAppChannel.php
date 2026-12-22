<?php

namespace App\Notifications\Channels;

use App\Actions\Integrations\RecordIntegrationProblem;
use App\Domain\WhatsApp\TemplateText;
use App\Enums\IntegrationKind;
use App\Enums\RoleName;
use App\Enums\TemplatePurpose;
use App\Integrations\Clients\WhatsAppApi;
use App\Integrations\Exceptions\MetaError;
use App\Models\Integration;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use App\Notifications\LeadAlert;

/** Urgent alerts on the executive's own WhatsApp. */
class WhatsAppChannel
{
    public function __construct(private readonly WhatsAppApi $whatsApp, private readonly RecordIntegrationProblem $problems) {}

    public static function reaches(User $user): bool
    {
        return ($user->whatsapp_phone || $user->phone) && $user->roleName() === RoleName::Executive
            && Integration::enabled(IntegrationKind::WhatsApp) !== null && WhatsAppTemplate::readyFor(TemplatePurpose::Alert) !== null;
    }

    public function send(User $user, LeadAlert $alert): void
    {
        $integration = Integration::enabled(IntegrationKind::WhatsApp);
        $template = WhatsAppTemplate::readyFor(TemplatePurpose::Alert);
        $to = $user->whatsapp_phone ?: $user->phone;

        // Things may have changed while the alert waited in the queue.
        if (! $integration || ! $template || ! $to || ! $user->is_active) {
            return;
        }

        $values = TemplateText::values($template, ['executive' => $user->name, 'alert_title' => $alert->title, 'alert_details' => $alert->body, 'alert_link' => url($alert->url)]);

        try {
            $id = $this->whatsApp->sendTemplate($integration, $to, $template, $values);
        } catch (MetaError $exception) {
            if ($exception->isTemporary) {
                throw $exception;
            }

            // The alert is still in the notification centre and in their email.
            $this->problems->handle($integration, "An alert to {$user->name} was not sent. {$exception->getMessage()}");

            return;
        }

        WhatsAppMessage::create(['user_id' => $user->id, 'whatsapp_template_id' => $template->id, 'direction' => WhatsAppMessage::OUT, 'external_id' => $id, 'body' => TemplateText::render($template, $values), 'status' => 'sent']);
    }
}
