<?php

namespace App\Exports;

use App\Domain\Imports\ImportColumns;
use App\Domain\Intake\Lookups;
use App\Domain\Support\MasterData;
use App\Enums\ImportKind;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/** The Excel file to fill in: our headings, today's lists as dropdowns, and a sheet that explains each column. */
class ImportTemplate implements Export, WithMultipleSheets
{
    public function __construct(private readonly ImportKind $kind, private readonly User $actor, private readonly MasterData $masterData) {}

    /** @return list<TextSheet> */
    public function sheets(): array
    {
        $lists = $this->lists();
        $ranges = [];

        foreach (array_values($lists) as $index => $names) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            $ranges[] = $names ? 'Lists!$'.$letter.'$2:$'.$letter.'$'.(count($names) + 1) : null;
        }

        $ranges = array_combine(array_keys($lists), $ranges);
        $sheets = [];
        $help = [['Sheet', 'Column', 'Needed', 'What to write']];

        foreach (ImportColumns::sheets($this->kind) as $key => $sheet) {
            $dropdowns = [];

            foreach (array_keys($sheet['columns']) as $index => $field) {
                $list = $this->listFor($key, $field);
                $help[] = [$sheet['title'], $sheet['columns'][$field]['label'], $sheet['columns'][$field]['required'] ? 'Yes' : 'No', self::HELP["{$key}.{$field}"] ?? self::HELP[$field] ?? 'Choose from the list'];

                if ($list && $ranges[$list]) {
                    $dropdowns[$index] = $ranges[$list];
                }
            }

            $sheets[] = new TemplateSheet($sheet['title'], array_column($sheet['columns'], 'label'), $dropdowns);
        }

        $rows = [array_keys($lists)];

        for ($row = 0, $most = max(array_map(count(...), $lists)); $row < $most; $row++) {
            $rows[] = array_values(array_map(fn (array $names) => $names[$row] ?? '', $lists));
        }

        return [...$sheets, new TextSheet('Lists', $rows), new TextSheet('Help', $help)];
    }

    private const HELP = [
        'name' => "The customer's name", 'mobile' => 'A 10-digit mobile number, such as 98400 12345', 'email' => 'Such as name@example.com',
        'leads.project' => 'Choose from the list. Leave it empty if you do not know', 'bhk' => 'The number of bedrooms, such as 2 or 2 BHK', 'budget_min' => 'Such as 45 L or 4500000', 'budget_max' => 'Such as 60 L or 1.2 Cr',
        'leads.location' => 'From the list. Separate several with commas', 'follow_up' => 'dd/mm/yyyy, today or later. A time can follow: 25/12/2026 4:30 pm. Left empty, the first call is due straight away',
        'owner' => 'The name of the executive. Left empty, the CRM assigns the lead', 'note' => 'Anything they said',
        'projects.name' => 'A name of 2 to 100 characters', 'address' => 'Up to 255 characters', 'possession' => 'dd/mm/yyyy', 'rera' => 'Up to 50 characters',
        'types.project' => 'As in the Projects sheet, or a project already in the CRM', 'units.project' => 'As in the Projects sheet, or a project already in the CRM',
        'kind' => 'Choose from the list. Left empty, it is an apartment', 'saleable_from' => 'Square feet of the smallest flat of this type', 'saleable_to' => 'Square feet of the largest. Leave it empty if all are the same',
        'carpet_from' => 'Square feet', 'carpet_to' => 'Square feet', 'rate' => 'Rupees, such as 4500', 'tower' => 'Such as A', 'number' => 'Such as A101', 'floor' => 'A number. Ground floor is 0',
        'units.type' => 'As in the Unit types sheet, such as 2 BHK', 'saleable' => 'Left empty, the size of the unit type', 'carpet' => 'Left empty, the size of the unit type', 'units.status' => 'Available. Enter units already sold as bookings',
    ];

    private function listFor(string $sheet, string $field): ?string
    {
        return match ("{$sheet}.{$field}") {
            'leads.source' => 'Sources',
            'leads.project', 'types.project', 'units.project' => 'Projects',
            'leads.location', 'projects.location' => 'Locations',
            'leads.owner' => 'People',
            'projects.status' => 'Project status',
            'types.kind' => 'Property types',
            'units.status' => 'Unit status',
            default => null,
        };
    }

    /** @return array<string, list<string>> */
    private function lists(): array
    {
        $lookups = new Lookups;
        $projects = $lookups->projects();
        $locations = ['Locations' => array_values($lookups->localities())];

        return $this->kind === ImportKind::Leads
            ? ['Sources' => array_values($lookups->sources()), 'Projects' => array_values($projects->filter(fn (Project $project) => $project->status->takesEnquiries())->pluck('name')->all()), 'People' => array_values(Lookups::people($this->actor)->pluck('name')->all())] + $locations
            : ['Projects' => array_values($projects->pluck('name')->all()), 'Project status' => array_values(ProjectStatus::choices()), 'Property types' => array_values($this->masterData->labels('property_type')), 'Unit status' => ['Available']] + $locations;
    }
}
