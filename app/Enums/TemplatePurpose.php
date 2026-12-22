<?php

namespace App\Enums;

enum TemplatePurpose: string
{
    case Outreach = 'outreach';
    case VisitReminder = 'visit_reminder';
    case Alert = 'alert';

    public function label(): string
    {
        return match ($this) {
            self::Outreach => 'Messages to customers',
            self::VisitReminder => 'Site visit reminders',
            self::Alert => 'Alerts to executives',
        };
    }

    /**
     * What each {{1}}, {{2}}… of the template can be filled with.
     *
     * @return array<string, string>
     */
    public function variables(): array
    {
        return match ($this) {
            self::Outreach => ['customer' => "Customer's name", 'project' => 'Project', 'executive' => "Executive's name", 'executive_phone' => "Executive's mobile", 'company' => 'Company name'],
            self::VisitReminder => ['customer' => "Customer's name", 'project' => 'Project', 'visit_time' => 'Visit date and time', 'executive' => "Executive's name", 'executive_phone' => "Executive's mobile", 'company' => 'Company name'],
            self::Alert => ['executive' => "Executive's name", 'alert_title' => 'What happened', 'alert_details' => 'Details', 'alert_link' => 'Link to the lead'],
        };
    }
}
