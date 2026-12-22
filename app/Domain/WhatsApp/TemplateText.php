<?php

namespace App\Domain\WhatsApp;

use App\Domain\Support\DateText;
use App\Domain\Support\PhoneNumber;
use App\Domain\Support\Settings;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\User;
use App\Models\WhatsAppTemplate;

/** Fills the blanks of an approved template. */
final class TemplateText
{
    public function __construct(private readonly Settings $settings) {}

    /** @return array<string, string> */
    public function forLead(Lead $lead, ?User $executive): array
    {
        return $this->forCustomer($lead->customer, $lead->project, $executive);
    }

    /** @return array<string, string> */
    public function forCustomer(Customer $customer, ?Project $project, ?User $executive): array
    {
        $company = $this->settings->string('company.name');

        return ['customer' => $customer->name, 'project' => $project->name ?? $company, 'executive' => $executive->name ?? $company, 'executive_phone' => PhoneNumber::display($executive?->phone), 'company' => $company];
    }

    /** @return array<string, string> */
    public function forVisit(SiteVisit $visit): array
    {
        $visit->loadMissing(['lead.customer', 'lead.project', 'assignee']);

        return ['visit_time' => $visit->scheduled_at->format('l, d/m/Y').' at '.DateText::time($visit->scheduled_at)] + $this->forLead($visit->lead, $visit->assignee);
    }

    /**
     * @param  array<string, string>  $facts
     * @return list<string>
     */
    public static function values(WhatsAppTemplate $template, array $facts): array
    {
        return array_map(fn (string $variable) => $facts[$variable] ?? '', array_slice($template->variables ?? [], 0, $template->blanks()));
    }

    /** @param  list<string>  $values */
    public static function render(WhatsAppTemplate $template, array $values): string
    {
        return (string) preg_replace_callback('/\{\{\s*(\d+)\s*\}\}/', fn (array $blank) => $values[(int) $blank[1] - 1] ?? '', $template->body);
    }
}
