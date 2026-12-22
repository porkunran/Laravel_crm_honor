<?php

namespace App\Livewire\Concerns;

use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Enums\PermissionName;
use App\Models\LeadSource;
use App\Models\Project;
use App\Models\User;
use Livewire\Attributes\Url;

/** One row of filters over a page of numbers, kept in the address so a view can be bookmarked. */
trait WithReportFilters
{
    #[Url(except: 'this_month')]
    public string $period = 'this_month';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: 'previous')]
    public string $compare = 'previous';

    #[Url(except: '')]
    public string $project = '';

    #[Url(except: '')]
    public string $source = '';

    #[Url(except: '')]
    public string $person = '';

    /** Choosing "Custom" starts from the dates that were on show. */
    public function updatedPeriod(string $value): void
    {
        if ($value === 'custom' && $this->from === '') {
            $month = Period::preset('this_month');
            [$this->from, $this->to] = [$month->from->toDateString(), $month->to->toDateString()];
        }
    }

    protected function chosenPeriod(): Period
    {
        return Period::preset($this->period, $this->from, $this->to);
    }

    protected function comparedPeriod(Period $period): Period
    {
        return $this->compare === 'last_year' ? $period->lastYear() : $period->previous();
    }

    protected function reportScope(User $viewer): ReportScope
    {
        return ReportScope::for($viewer, (int) $this->project ?: null, (int) $this->source ?: null, (int) $this->person ?: null);
    }

    /** @return array{projects: array<int, string>, sources: array<int, string>, people: array<int, string>} */
    protected function reportOptions(User $viewer): array
    {
        /** @var array{projects: array<int, string>, sources: array<int, string>, people: array<int, string>} */
        return [
            'projects' => Project::query()->where('is_draft', false)->orderBy('name')->pluck('name', 'id')->all(),
            'sources' => LeadSource::query()->orderBy('sort_order')->pluck('name', 'id')->all(),
            'people' => $viewer->can(PermissionName::ViewTeam->value) ? User::query()->visibleTo($viewer)->orderBy('name')->pluck('name', 'id')->all() : [],
        ];
    }
}
