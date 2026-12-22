<?php

namespace App\Domain\Matching;

use App\Domain\Support\PhoneNumber;
use App\Domain\Support\Settings;
use App\Enums\IntegrationKind;
use App\Enums\TemplatePurpose;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\ProjectMatch;
use App\Models\User;
use App\Models\WhatsAppTemplate;

/** What we write to a customer about a project that fits, and whether the CRM may send it by WhatsApp itself. */
final class Outreach
{
    public function __construct(private readonly Settings $settings) {}

    /** The CRM can send when WhatsApp is connected and the customer wrote within a day, or agreed and a template is approved. */
    public function sendsWhatsApp(Customer $customer): bool
    {
        return Integration::enabled(IntegrationKind::WhatsApp) !== null && ($customer->whatsAppWindowOpen() || $this->template($customer) !== null);
    }

    public function template(Customer $customer): ?WhatsAppTemplate
    {
        return $customer->agreedToWhatsApp() ? WhatsAppTemplate::readyFor(TemplatePurpose::Outreach) : null;
    }

    public function subject(ProjectMatch $match): string
    {
        return "{$match->project->name}: {$match->configuration->name()} homes that fit what you looked for";
    }

    public function message(ProjectMatch $match, User $sender): string
    {
        $match->loadMissing(['customer', 'requirement.localities', 'project.locality', 'configuration.propertyType']);
        ['project' => $project, 'configuration' => $type] = $match->getRelations();

        $looked = $match->requirement->summary();
        $place = implode(', ', array_filter([$project->name, $project->locality?->name]));
        $phone = PhoneNumber::display($sender->phone);

        return implode("\n\n", [
            "Hello {$match->customer->name},",
            $looked === '' ? 'You asked us about a home earlier. This one may suit you:' : "You told us you were looking for {$looked}. This one may suit you:",
            "{$place}\n{$type->name()}, {$type->sizeLabel()}, {$type->priceLabel()} plus GST and registration".($project->possession_on ? "\nPossession {$project->possession_on->format('F Y')}" : ''),
            'Shall I send you the details, or plan a visit?',
            implode("\n", array_filter([$sender->name, $this->settings->string('company.name'), $phone])),
        ]);
    }
}
