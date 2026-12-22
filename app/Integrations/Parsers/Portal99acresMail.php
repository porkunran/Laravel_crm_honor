<?php

namespace App\Integrations\Parsers;

class Portal99acresMail extends PortalMailParser
{
    public function sourceKey(): string
    {
        return '99acres';
    }

    public function portal(): string
    {
        return '99acres';
    }

    protected function labels(): array
    {
        return [
            'name' => ['Name', 'Customer Name', 'Contact Person'],
            'phone' => ['Mobile', 'Mobile No', 'Mobile Number', 'Phone', 'Phone No', 'Contact Number'],
            'email' => ['Email', 'Email ID', 'E-mail', 'Email Address'],
            'listing' => ['Property', 'Listing', 'Project', 'Project Name', 'Property Title'],
            'budget' => ['Budget', 'Budget Range', 'Price Range'],
            'message' => ['Message', 'Query', 'Requirement', 'Comments', 'Remarks'],
        ];
    }

    protected function listingInSubject(string $subject): ?string
    {
        return preg_match('/(?:response|enquiry|query|interest)\s+(?:on|for|in)\s+(?:your\s+(?:listing|property|project)\s+)?[‘\'"]?(.+?)[’\'"]?\s*(?:on 99acres.*|\||-\s*99acres.*|$)/iu', $subject, $parts) === 1 ? trim($parts[1]) : null;
    }
}
