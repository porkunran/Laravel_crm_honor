<?php

namespace App\Integrations\Adapters;

use App\Domain\Intake\RequirementText;
use App\Integrations\Contracts\InboundAdapter;
use App\Integrations\LeadData;
use App\Models\InboundEvent;

/** A signed post from our own website. Field names are listed in docs/integrations.md. */
class WebsiteForm implements InboundAdapter
{
    public function parse(InboundEvent $event): LeadData
    {
        $form = collect((array) $event->payload)->filter(fn (mixed $value) => is_scalar($value))->map(fn (mixed $value) => trim((string) $value));
        $value = fn (string ...$keys): ?string => $form->only($keys)->first(fn (string $text) => $text !== '');
        $budget = RequirementText::budget($value('budget'));

        return new LeadData(
            sourceKey: 'website',
            name: $value('name', 'full_name'),
            phone: $value('mobile', 'phone'),
            email: $value('email'),
            projectHint: $value('project'),
            formName: $value('form') ?? 'Website form',
            message: implode("\n", array_filter([$value('message'), ($campaign = $value('campaign', 'utm_campaign')) ? "Campaign: {$campaign}" : null, ($page = $value('page')) ? "Page: {$page}" : null])) ?: null,
            bhk: RequirementText::bhk($value('bhk')) ?? (ctype_digit((string) $value('bhk')) && (int) $value('bhk') > 0 ? min(4, (int) $value('bhk')) : null),
            budgetMin: $budget['min'],
            budgetMax: $budget['max'],
            locationHint: $value('location'),
            agreedToWhatsApp: filter_var($value('whatsapp_consent'), FILTER_VALIDATE_BOOL),
        );
    }
}
