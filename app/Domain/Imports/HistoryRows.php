<?php

namespace App\Domain\Imports;

use App\Domain\Support\MasterData;
use App\Domain\Support\WorkingHours;
use App\Enums\ImportKind;
use App\Enums\SystemStage;
use App\Models\Lead;
use App\Models\User;
use Carbon\CarbonImmutable;

/** Checks rows of an old CRM's leads. Dates are in the past, projects may be sold out, and people may have left. */
final class HistoryRows extends LeadRows
{
    protected const NOTE_LENGTH = 5_000;

    private readonly OldNames $names;

    /** @param  array<string, array<int|string, mixed>>  $chosen  what the old names are here, by list and name key */
    public function __construct(User $importer, WorkingHours $hours, MasterData $masterData, array $chosen)
    {
        parent::__construct($importer, $hours);
        $this->names = new OldNames($importer, $masterData, $chosen);
    }

    /** @param  array<string, string>  $row */
    public function check(array $row): RowCheck
    {
        $check = new RowCheck;
        $row += array_fill_keys(array_keys(ImportColumns::sheets(ImportKind::History)['leads']['columns']), '');

        $customer = $this->person($check, $row);
        $check->values['old'] = [];
        $this->status($check, $row);
        $this->source($check, $row['source']);
        $this->project($check, $row['project']);
        $this->requirement($check, $row);
        $this->locations($check, $row['location']);
        $this->owner($check, $row['owner']);
        $this->dates($check, $row);

        if ($customer?->do_not_contact_at && ($check->values['stage'] ?? null)?->system_meaning->isOpen()) {
            $check->problem('status', 'This customer asked not to be contacted, so the lead can\'t be open');
        }

        // The same file twice, or the same lead in two exports, is one lead. Another enquiry of the same customer is not.
        $check->isExisting = false;

        if ($check->matchKey && ($check->values['enquired_at'] ?? null)) {
            $check->sameKey = implode('|', [$check->matchKey, $check->values['project_id'] ?? 0, $check->values['enquired_at']]);
            $check->isExisting = $customer !== null && Lead::query()->where('customer_id', $customer->id)->where('project_id', $check->values['project_id'] ?? null)->where('created_at', $check->values['enquired_at'])->exists();
        }

        return $check;
    }

    /** @param  array<string, string>  $row */
    private function status(RowCheck $check, array $row): void
    {
        $status = $this->names->status($row['status']);

        if ($status === null) {
            $this->undecided($check, 'status', $row['status']);

            return;
        }

        $check->values += $status;
        $check->values['missed_calls'] = $status['call_status']?->system_key === 'call_status.rnr' ? OldStatusGuess::missedCalls($row['status']) : 0;
        $this->keep($check, 'Status', $row['status']);
        $this->keep($check, 'Lost reason', $row['lost_reason']);

        // The reason in the row says more than the one chosen for the whole status.
        if ($status['stage']->system_meaning === SystemStage::Lost && $row['lost_reason'] !== '') {
            $id = $this->names->id('lost_reason', $row['lost_reason']);
            $id === null ? $this->undecided($check, 'lost_reason', $row['lost_reason']) : $check->values['reason_id'] = $id;
        }

        $check->values += ['reason_id' => $status['reason']?->id];
    }

    protected function source(RowCheck $check, string $name): void
    {
        $check->values['source_id'] = $id = $this->names->id('source', $name);

        if ($id === null) {
            $this->undecided($check, 'source', $name);
        } elseif ($this->names->known('source', $name) === null) {
            $this->keep($check, 'Source', $name);
        }
    }

    protected function project(RowCheck $check, string $name): void
    {
        $id = $name === '' ? OldNames::NONE : $this->names->id('project', $name);
        $check->values['project_id'] = $id ?: null;
        $check->values['project_unknown'] = $id === OldNames::NONE;

        if ($id === null) {
            $this->undecided($check, 'project', $name);
        } elseif ($name !== '' && $this->names->known('project', $name) === null) {
            $this->keep($check, 'Project', $name);
        }
    }

    /** A place we don't have is kept as text: thousands of old rows can't each wait for one. */
    protected function locations(RowCheck $check, string $names): void
    {
        $parts = array_values(array_filter(array_map(trim(...), preg_split('/[,;\/]/', $names) ?: [])));
        $ids = array_map($this->lookups->locality(...), $parts);
        $check->values['locality_ids'] = array_values(array_unique(array_filter($ids)));

        if (in_array(null, $ids, true)) {
            $this->keep($check, 'Location', $names);
        }
    }

    protected function owner(RowCheck $check, string $name): void
    {
        $id = $name === '' ? OldNames::NONE : $this->names->id('owner', $name);
        $check->values['owner'] = $id ? $this->names->user($id) : null;
        $this->keep($check, 'Owner', $name);

        if ($id === null) {
            $this->undecided($check, 'owner', $name);
        }
    }

    /** @param  array<string, string>  $row */
    private function dates(RowCheck $check, array $row): void
    {
        $now = CarbonImmutable::now()->startOfSecond();
        $enquired = $this->past($check, 'enquired_on', $row['enquired_on'], $now);
        $check->values['enquired_at'] = $enquired?->toDateTimeString();

        if ($row['enquired_on'] === '') {
            $check->problem('enquired_on', 'Enter the date of the enquiry as dd/mm/yyyy');
        }

        foreach (['last_follow_up' => 'The last follow-up', 'closed_on' => 'The closed date'] as $field => $what) {
            $at = $this->past($check, $field, $row[$field], $now);

            if ($at && $enquired && $at->lt($enquired)) {
                $at->isSameDay($enquired) ? $at = $enquired : $check->problem($field, "{$what} is before the enquiry date");
            }

            $check->values[$field] = $at?->toDateTimeString();
        }

        $next = $row['follow_up'] === '' ? null : RowCheck::date($row['follow_up']);
        $check->values['follow_up'] = $next?->gte(CarbonImmutable::today()) ? $next->toDateTimeString() : null;

        if ($next === null && $row['follow_up'] !== '') {
            $check->problem('follow_up', 'Not a real date. Write it as dd/mm/yyyy');
        } elseif ($next && ! $check->values['follow_up']) {
            $this->keep($check, 'Next follow-up was', $row['follow_up'] === (string) (float) $row['follow_up'] ? $next->format('d/m/Y') : $row['follow_up']);
        }
    }

    /** A date without a time means 10 am, as everywhere. */
    private function past(RowCheck $check, string $field, string $text, CarbonImmutable $now): ?CarbonImmutable
    {
        if ($text === '') {
            return null;
        }

        $at = RowCheck::date($text);

        if ($at === null || $at->year < 1990) {
            $check->problem($field, 'Not a real date. Write it as dd/mm/yyyy');

            return null;
        }

        if ($at->gt($now)) {
            $check->problem($field, 'This date is still to come');

            return null;
        }

        return ($at->isStartOfDay() ? $at->setTime(10, 0) : $at)->min($now);
    }

    private function undecided(RowCheck $check, string $field, string $name): void
    {
        $check->problem($field, $name === '' ? 'Empty. Fill it in, or go back and choose what empty means' : "Nobody has chosen yet what \"{$name}\" is here. Go back to the old names, or change it");
    }

    /** For the timeline, so nothing the old CRM knew is lost. */
    private function keep(RowCheck $check, string $label, string $text): void
    {
        if ($text !== '') {
            $check->values['old'][] = "{$label}: {$text}";
        }
    }
}
