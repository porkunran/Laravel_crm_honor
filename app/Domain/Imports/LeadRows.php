<?php

namespace App\Domain\Imports;

use App\Domain\Intake\Lookups;
use App\Domain\Intake\NameMatcher;
use App\Domain\Intake\RequirementText;
use App\Domain\Support\Money;
use App\Domain\Support\PhoneNumber;
use App\Domain\Support\WorkingHours;
use App\Enums\ImportKind;
use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use App\Rules\CustomerRules;
use App\Rules\RequirementRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Checks rows of a lead sheet with the rules of the Add lead form. Only name, mobile and source are needed. */
class LeadRows
{
    protected const NOTE_LENGTH = 2_000;

    protected readonly Lookups $lookups;

    /** @var Collection<int, User> */
    private readonly Collection $people;

    /** @var array<int, string> */
    private readonly array $openProjects;

    public function __construct(User $importer, protected readonly WorkingHours $hours)
    {
        $this->lookups = new Lookups;
        $this->people = Lookups::people($importer);
        $this->openProjects = $this->lookups->projects()->filter(fn (Project $project) => $project->status->takesEnquiries())->map(fn (Project $project) => $project->name)->all();
    }

    /** @param  array<string, string>  $row */
    public function check(array $row): RowCheck
    {
        $check = new RowCheck;
        $row += array_fill_keys(array_keys(ImportColumns::sheets(ImportKind::Leads)['leads']['columns']), '');

        if ($this->person($check, $row)?->do_not_contact_at) {
            $check->problem('mobile', 'This customer asked not to be contacted');
        }

        $this->source($check, $row['source']);
        $this->project($check, $row['project']);
        $this->requirement($check, $row);
        $this->locations($check, $row['location']);
        $this->followUp($check, $row['follow_up']);
        $this->owner($check, $row['owner']);

        return $check;
    }

    /**
     * @param  array<string, string>  $row
     * @return Customer|null who has this mobile already
     */
    protected function person(RowCheck $check, array $row): ?Customer
    {
        $data = ['name' => $row['name'], 'mobile' => $row['mobile'], 'email' => $row['email'] ?: null, 'message' => $row['note'] ?: null];
        $errors = Validator::make($data, CustomerRules::rules() + ['message' => ['nullable', 'string', 'max:'.static::NOTE_LENGTH]], CustomerRules::messages() + ['message.max' => 'Shorten the note to '.number_format(static::NOTE_LENGTH).' characters'])->errors();

        foreach (['name' => 'name', 'mobile' => 'mobile', 'email' => 'email', 'message' => 'note'] as $rule => $field) {
            if ($errors->has($rule)) {
                $digits = (string) preg_replace('/\D/', '', $row['mobile']);
                $check->problem($field, $rule === 'mobile' && $digits !== '' && strlen($digits) < 10 ? 'Has '.strlen($digits).' digits; a mobile needs 10' : $errors->first($rule));
            }
        }

        $check->values = $data;
        $phone = PhoneNumber::toE164($row['mobile']);

        if (! $phone || $errors->has('mobile')) {
            return null;
        }

        $customer = Customer::query()->where('primary_phone', $phone)->first();
        $check->matchKey = $phone;
        $check->isExisting = $customer !== null;

        return $customer;
    }

    protected function source(RowCheck $check, string $name): void
    {
        $check->values['source_id'] = $id = $this->lookups->source($name);

        if ($id === null) {
            $this->unknown($check, 'source', $name, $name === '' ? 'Source is required' : 'Not a source in the CRM', $this->lookups->sources());
        }
    }

    protected function project(RowCheck $check, string $name): void
    {
        $isAny = in_array(NameMatcher::key($name), ['any', 'anynotsure', 'notsure'], true);
        $project = $isAny ? null : $this->lookups->project($name);
        $check->values['project_id'] = $project?->id;
        $check->values['project_unknown'] = $name === '';

        if ($project && ! $project->status->takesEnquiries()) {
            $check->problem('project', "{$project->name} takes no new enquiries ({$project->status->label()})");
        } elseif ($name !== '' && ! $isAny && ! $project) {
            $this->unknown($check, 'project', $name, 'Not a project in the CRM', $this->openProjects);
        }
    }

    /** @param  array<string, string>  $row */
    protected function requirement(RowCheck $check, array $row): void
    {
        $bhk = RequirementText::bhk($row['bhk']) ?? (preg_match('/^\s*([1-9])\s*\+?\s*$/', $row['bhk'], $parts) === 1 ? min(4, (int) $parts[1]) : null);
        [$min, $max] = [$row['budget_min'], $row['budget_max']];

        // Many sheets have one Budget column with "45 L - 50 L" in it.
        if ($max === '' && preg_match('/\d.*(?:-|–|\bto\b).*\d/iu', $min) === 1) {
            $range = RequirementText::budget($min);
            [$min, $max] = [(string) ($range['min'] ?? $min), (string) ($range['max'] ?? '')];
        }

        if ($row['bhk'] !== '' && $bhk === null) {
            $check->problem('bhk', 'Enter the bedrooms as a number, such as 2 or 2 BHK');
        }

        $data = ['budget_min' => $min ?: null, 'budget_max' => $max ?: null];
        $errors = Validator::make($data, array_intersect_key(RequirementRules::rules($data, budgetRequired: false), $data), RequirementRules::messages())->errors();

        foreach (['budget_min', 'budget_max'] as $field) {
            if ($errors->has($field)) {
                $swapped = $field === 'budget_max' && $errors->first($field) === 'Maximum must be more than minimum';
                $check->problem($field, $swapped ? '"To" is less than "From"' : $errors->first($field), $swapped ? 'Swap' : null, $swapped ? ['budget_min' => $max, 'budget_max' => $min] : null);
            }
        }

        $check->values += ['bhk' => $bhk, 'budget_min' => $min ? Money::parse($min) : null, 'budget_max' => $max ? Money::parse($max) : null];
    }

    protected function locations(RowCheck $check, string $names): void
    {
        $ids = [];
        $parts = array_values(array_filter(array_map(trim(...), preg_split('/[,;\/]/', $names) ?: [])));

        foreach ($parts as $index => $name) {
            $id = $this->lookups->locality($name);

            if ($id) {
                $ids[] = $id;

                continue;
            }

            $closest = NameMatcher::closest($name, $this->lookups->localities());
            $better = $closest ? $this->lookups->localities()[$closest] : null;
            $check->problem('location', count($parts) > 1 ? "\"{$name}\" is not in the locations" : 'Not found in locations', $better ? "Use \"{$better}\"" : null, $better ? ['location' => implode(', ', array_replace($parts, [$index => $better]))] : null);
        }

        $check->values['locality_ids'] = array_values(array_unique($ids));
    }

    private function followUp(RowCheck $check, string $text): void
    {
        $check->values['follow_up'] = null;

        if ($text === '') {
            return;
        }

        $at = RowCheck::date($text);

        if ($at === null) {
            $check->problem('follow_up', 'Not a real date. Write it as dd/mm/yyyy');
        } elseif ($at->lt(CarbonImmutable::today())) {
            $check->problem('follow_up', 'This date has passed. Pick a time from now on');
        } else {
            $check->values['follow_up'] = $at->toDateTimeString();
        }
    }

    /** A date without a time means 10 am, or as soon as possible when that has gone. */
    public function followUpTime(string $stored): CarbonImmutable
    {
        $at = CarbonImmutable::parse($stored);
        $at = $at->isStartOfDay() ? $at->setTime(10, 0) : $at;

        return $at->isPast() ? $this->hours->clamp(CarbonImmutable::now()->addMinutes(15)) : $at;
    }

    private function owner(RowCheck $check, string $name): void
    {
        $check->values['owner_id'] = null;

        if ($name === '') {
            return;
        }

        $names = $this->people->pluck('name', 'id')->all();
        $id = $this->people->firstWhere('email', Str::lower($name))->id ?? null;
        $same = array_filter($names, fn (string $known) => NameMatcher::key($known) === NameMatcher::key($name));

        if (! $id && count($same) > 1) {
            $check->problem('owner', "More than one person is called {$name}. Use their email address");
        } elseif ($id || $same) {
            $check->values['owner_id'] = $id ?? array_key_first($same);
        } else {
            $this->unknown($check, 'owner', $name, "No active person named {$name}", $names);
        }
    }

    /** @param  array<int, string>  $names */
    private function unknown(RowCheck $check, string $field, string $typed, string $message, array $names): void
    {
        $closest = NameMatcher::closest($typed, $names);
        $check->problem($field, $message, $closest ? "Use \"{$names[$closest]}\"" : null, $closest ? [$field => $names[$closest]] : null);
    }
}
