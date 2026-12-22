<?php

namespace App\Domain\Imports;

use App\Domain\Intake\NameMatcher;
use App\Enums\ImportKind;

/** The sheets and columns each import reads, and the other headings people use for them. */
final class ImportColumns
{
    /** @return array<string, array{title: string, columns: array<string, array{label: string, required: bool, also: list<string>}>}> */
    public static function sheets(ImportKind $kind): array
    {
        return match ($kind) {
            ImportKind::Leads => [
                'leads' => ['title' => 'Leads', 'columns' => [
                    'name' => self::column('Name', true, 'Customer', 'Customer name', 'Full name', 'Client name'),
                    'mobile' => self::column('Mobile', true, 'Mobile number', 'Mobile no', 'Phone', 'Phone number', 'Phone no', 'Contact', 'Contact number', 'Contact no'),
                    'source' => self::column('Source', true, 'Lead source', 'Came from'),
                    'email' => self::column('Email', false, 'Email ID', 'Mail', 'Email address'),
                    'project' => self::column('Project', false, 'Project name', 'Interested in'),
                    'bhk' => self::column('BHK', false, 'Bedrooms', 'Flat type', 'Unit type'),
                    'budget_min' => self::column('Budget from', false, 'Budget', 'Minimum budget', 'Min budget'),
                    'budget_max' => self::column('Budget to', false, 'Maximum budget', 'Max budget'),
                    'location' => self::column('Location', false, 'Locations', 'Preferred location', 'Area', 'Locality'),
                    'follow_up' => self::column('Next follow-up', false, 'Follow-up', 'Follow up date', 'Next follow up date', 'Callback date'),
                    'owner' => self::column('Assigned to', false, 'Executive', 'Owner', 'Sales person', 'Assigned'),
                    'note' => self::column('Note', false, 'Notes', 'Remarks', 'Comments', 'Message'),
                ]],
            ],
            ImportKind::History => [
                'leads' => ['title' => 'Leads', 'columns' => [
                    'name' => self::column('Name', true, 'Customer', 'Customer name', 'Full name', 'Client name', 'Lead name'),
                    'mobile' => self::column('Mobile', true, 'Mobile number', 'Mobile no', 'Phone', 'Phone number', 'Phone no', 'Contact', 'Contact number', 'Contact no'),
                    'enquired_on' => self::column('Enquiry date', true, 'Created', 'Created on', 'Created at', 'Created date', 'Created time', 'Lead date', 'Date', 'Enquired on', 'Received on', 'Received date', 'Date added'),
                    'status' => self::column('Status', true, 'Lead status', 'Stage', 'Lead stage', 'Current status', 'Disposition'),
                    'source' => self::column('Source', true, 'Lead source', 'Came from'),
                    'owner' => self::column('Assigned to', false, 'Executive', 'Owner', 'Lead owner', 'Sales person', 'Assigned', 'Telecaller', 'Agent'),
                    'last_follow_up' => self::column('Last follow-up', false, 'Last follow up date', 'Last contacted', 'Last contacted on', 'Last call', 'Last call date', 'Last activity', 'Last updated', 'Modified', 'Updated at'),
                    'follow_up' => self::column('Next follow-up', false, 'Follow-up', 'Follow up date', 'Next follow up date', 'Callback date', 'Next call'),
                    'closed_on' => self::column('Closed date', false, 'Closed on', 'Booking date', 'Booked on', 'Lost date', 'Lost on', 'Won date'),
                    'lost_reason' => self::column('Lost reason', false, 'Reason', 'Reason for lost', 'Closing reason', 'Close reason', 'Rejection reason'),
                    'email' => self::column('Email', false, 'Email ID', 'Mail', 'Email address'),
                    'project' => self::column('Project', false, 'Project name', 'Interested in', 'Property'),
                    'bhk' => self::column('BHK', false, 'Bedrooms', 'Flat type', 'Unit type'),
                    'budget_min' => self::column('Budget from', false, 'Budget', 'Minimum budget', 'Min budget'),
                    'budget_max' => self::column('Budget to', false, 'Maximum budget', 'Max budget'),
                    'location' => self::column('Location', false, 'Locations', 'Preferred location', 'Area', 'Locality'),
                    'note' => self::column('Notes', false, 'Note', 'Remarks', 'Comments', 'Description', 'Message'),
                ]],
            ],
            ImportKind::Projects => [
                'projects' => ['title' => 'Projects', 'columns' => [
                    'name' => self::column('Project', true, 'Project name', 'Name'),
                    'location' => self::column('Location', true, 'Locality', 'Area'),
                    'status' => self::column('Status', true, 'Project status'),
                    'address' => self::column('Address', false),
                    'possession' => self::column('Possession date', false, 'Possession', 'Handover date'),
                    'rera' => self::column('RERA number', false, 'RERA', 'RERA no'),
                ]],
                'types' => ['title' => 'Unit types', 'columns' => [
                    'project' => self::column('Project', true, 'Project name'),
                    'bhk' => self::column('BHK', true, 'Bedrooms'),
                    'kind' => self::column('Property type', false, 'Type', 'Kind'),
                    'saleable_from' => self::column('Saleable from', true, 'Area from', 'Saleable sq ft from', 'Saleable area from'),
                    'saleable_to' => self::column('Saleable to', false, 'Area to', 'Saleable sq ft to', 'Saleable area to'),
                    'carpet_from' => self::column('Carpet from', true, 'Carpet sq ft from', 'Carpet area from'),
                    'carpet_to' => self::column('Carpet to', false, 'Carpet sq ft to', 'Carpet area to'),
                    'rate' => self::column('Rate per saleable sq ft', true, 'Rate', 'Rate per sq ft', 'Price per sq ft'),
                ]],
                'units' => ['title' => 'Units', 'columns' => [
                    'project' => self::column('Project', true, 'Project name'),
                    'tower' => self::column('Tower', false, 'Block'),
                    'number' => self::column('Unit no', true, 'Unit', 'Unit number', 'Flat no', 'Door no'),
                    'floor' => self::column('Floor', false),
                    'type' => self::column('Unit type', true, 'Type', 'BHK'),
                    'saleable' => self::column('Saleable sq ft', false, 'Saleable area', 'Saleable'),
                    'carpet' => self::column('Carpet sq ft', false, 'Carpet area', 'Carpet'),
                    'status' => self::column('Status', true, 'Unit status'),
                ]],
            ],
        };
    }

    public static function label(ImportKind $kind, string $sheet, string $field): string
    {
        return self::sheets($kind)[$sheet]['columns'][$field]['label'] ?? $field;
    }

    /**
     * Matches the headings of one sheet to our columns; each heading is used once.
     *
     * @param  list<string>  $headings
     * @return array<string, int|null>
     */
    public static function match(ImportKind $kind, string $sheet, array $headings): array
    {
        $keys = array_map(NameMatcher::key(...), $headings);
        $columns = self::sheets($kind)[$sheet]['columns'];
        $found = [];

        // Our own names first, so "Unit type" is never taken by a column that only also goes by it.
        foreach ([fn (array $column) => [$column['label']], fn (array $column) => $column['also']] as $names) {
            foreach ($columns as $field => $column) {
                foreach (isset($found[$field]) ? [] : $names($column) as $name) {
                    $index = array_search(NameMatcher::key($name), $keys, true);

                    if ($index !== false && ! in_array($index, $found, true)) {
                        $found[$field] = $index;

                        break;
                    }
                }
            }
        }

        return array_replace(array_map(fn () => null, $columns), $found);
    }

    /** @return array{label: string, required: bool, also: list<string>} */
    private static function column(string $label, bool $required, string ...$also): array
    {
        return ['label' => $label, 'required' => $required, 'also' => array_values($also)];
    }
}
