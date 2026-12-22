<?php

namespace App\Integrations\Parsers;

class HousingMail extends PortalMailParser
{
    public function sourceKey(): string
    {
        return 'housing';
    }

    public function portal(): string
    {
        return 'Housing.com';
    }

    protected function labels(): array
    {
        return [
            'name' => ['Name', 'Lead Name', 'Buyer Name', 'Customer Name'],
            'phone' => ['Phone', 'Phone Number', 'Mobile', 'Mobile Number', 'Contact'],
            'email' => ['Email', 'Email ID', 'E-mail', 'Email Address'],
            'listing' => ['Project', 'Project Name', 'Property', 'Listing'],
            'budget' => ['Budget', 'Budget Range', 'Price Range'],
            'message' => ['Message', 'Query', 'Requirement', 'Comments', 'Remarks'],
        ];
    }

    protected function listingInSubject(string $subject): ?string
    {
        return preg_match('/(?:lead|enquiry|interest)\s+(?:for|in|on)\s+(.+?)\s*(?:on housing.*|from housing.*|\||$)/iu', $subject, $parts) === 1 ? trim($parts[1]) : null;
    }
}
