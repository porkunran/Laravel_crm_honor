<?php

namespace App\Integrations\Parsers;

class MagicbricksMail extends PortalMailParser
{
    public function sourceKey(): string
    {
        return 'magicbricks';
    }

    public function portal(): string
    {
        return 'Magicbricks';
    }

    protected function labels(): array
    {
        return [
            'name' => ['Name', 'Sender Name', 'Buyer Name', 'Contact Name'],
            'phone' => ['Mobile', 'Mobile No', 'Mobile Number', 'Contact No', 'Contact Number', 'Phone'],
            'email' => ['Email', 'Email ID', 'E-mail', 'Email Address'],
            'listing' => ['Property', 'Project', 'Project Name', 'Property Details', 'Interested In'],
            'budget' => ['Budget', 'Budget Range', 'Price Range'],
            'message' => ['Message', 'Query', 'Requirement', 'Comments', 'Remarks'],
        ];
    }

    protected function listingInSubject(string $subject): ?string
    {
        return preg_match('/(?:interested in|contacted you for|enquiry for|response for)\s+(?:your\s+(?:property|project)\s+)?(.+?)\s*(?:on magicbricks.*|\||$)/iu', $subject, $parts) === 1 ? trim($parts[1]) : null;
    }
}
