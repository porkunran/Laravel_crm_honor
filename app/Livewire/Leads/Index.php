<?php

namespace App\Livewire\Leads;

use App\Actions\Leads\SaveLeadFilter;
use App\Domain\Support\MasterData;
use App\Enums\CustomFieldEntity;
use App\Enums\PermissionName;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Import;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Project;
use App\Models\SavedFilter;
use App\Models\User;
use App\Queries\CustomFieldAnswers;
use App\Queries\CustomFieldFilter;
use App\Queries\LeadListQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Leads')]
#[On('lead-updated')]
class Index extends Component
{
    use WithFormFeedback, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $show = 'all';

    #[Url(except: '')]
    public string $stage = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $project = '';

    #[Url(except: '')]
    public string $source = '';

    #[Url(except: '')]
    public ?string $owner = '';

    #[Url(except: '')]
    public string $priority = '';

    /** @var array<string, string|null> filters on custom fields, by form name */
    #[Url(as: 'f', except: [])]
    public array $custom = [];

    public bool $filtersOpen = false;

    public string $filterName = '';

    /** Managers tick leads to give them to someone else. */
    public bool $selecting = false;

    /** @var list<string> lead ids */
    public array $selected = [];

    /** The newest lead when the page was opened, to say what has arrived since. */
    #[Locked]
    public int $seenId = 0;

    public function mount(): void
    {
        $this->authorize('viewAny', Lead::class);
        $this->seenId = (int) Lead::query()->max('id');
    }

    public function updated(string $property): void
    {
        if (! in_array(strtok($property, '.'), ['filterName', 'filtersOpen', 'selecting', 'selected'], true)) {
            $this->startOver();
        }
    }

    /** A ticked lead that the new filters hide must not be moved unseen. */
    private function startOver(): void
    {
        $this->reset('selected');
        $this->resetPage();
    }

    #[On('leads-reassigned')]
    public function stopSelecting(): void
    {
        $this->reset('selecting', 'selected');
    }

    public function seeNew(): void
    {
        $this->clearFilters();
        $this->reset('search');
        $this->show = 'new';
        $this->seenId = (int) Lead::query()->max('id');
    }

    public function startSelecting(): void
    {
        $this->authorize('reassign', Lead::class);
        $this->selecting = true;
    }

    /** @param  list<int>  $ids  the open leads on this page */
    public function selectPage(array $ids): void
    {
        $ids = array_map(strval(...), $ids);
        $this->selected = array_diff($ids, $this->selected) ? array_values(array_unique([...$this->selected, ...$ids])) : array_values(array_diff($this->selected, $ids));
    }

    public function choose(string $chip): void
    {
        $this->show = array_key_exists($chip, LeadListQuery::CHIPS) ? $chip : 'all';
        $this->startOver();
    }

    public function clearFilters(): void
    {
        $this->reset('custom', ...LeadListQuery::FILTERS);
        $this->startOver();
    }

    public function saveFilter(SaveLeadFilter $action): void
    {
        $this->submit(function () use ($action) {
            $this->validate(['filterName' => ['required', 'string', 'max:50']], ['filterName.*' => 'Enter a name of up to 50 characters']);
            $action->handle($this->user(), $this->filterName, array_filter($this->filters() + ['show' => $this->show]));
        });

        $this->reset('filterName');
        $this->filtersOpen = false;
        $this->notify('Filter saved');
    }

    public function applyFilter(int $id): void
    {
        $filter = SavedFilter::findOrFail($id);
        $this->authorize('update', $filter);

        $this->clearFilters();

        foreach (array_intersect_key($filter->filters, array_flip([...LeadListQuery::FILTERS, 'show'])) as $name => $value) {
            $this->{$name} = (string) $value;
        }

        $this->custom = CustomFieldFilter::only($filter->filters);
    }

    public function deleteFilter(int $id): void
    {
        $filter = SavedFilter::findOrFail($id);
        $this->authorize('delete', $filter);
        $filter->delete();
        $this->notify('Saved filter removed');
    }

    public function render(LeadListQuery $leads, MasterData $masterData, CustomFieldAnswers $answers): View
    {
        $user = $this->user();
        $isManager = $user->can(PermissionName::ViewTeam->value);
        $chips = array_diff_key(LeadListQuery::CHIPS, $isManager ? [] : ['unassigned' => true]);

        return view('livewire.leads.index', [
            'leads' => $leads->get($user, $this->show, $this->search, $this->filters())->paginate(25),
            'counts' => $leads->counts($user, $this->search, $this->filters()),
            'chips' => $chips,
            'activeFilters' => count(array_filter($this->filters())),
            'savedFilters' => SavedFilter::query()->where('user_id', $user->id)->orderBy('name')->get(),
            'isManager' => $isManager,
            'customFields' => $answers->fields(CustomFieldEntity::Lead),
            'arrived' => $leads->arrivedSince($user, $this->seenId),
            'mayImport' => $user->can('create', Import::class),
            'options' => [
                'stages' => $masterData->labels('stage'),
                'statuses' => $masterData->labels('call_status'),
                'projects' => ['any' => 'Any / not sure'] + Project::query()->orderBy('name')->pluck('name', 'id')->all(),
                'sources' => LeadSource::query()->orderBy('sort_order')->pluck('name', 'id')->all(),
                'people' => $isManager ? User::query()->visibleTo($user)->orderBy('name')->pluck('name', 'id')->all() : [],
            ],
        ]);
    }

    /** @return array<string, string> */
    private function filters(): array
    {
        return array_map(strval(...), $this->only(LeadListQuery::FILTERS)) + CustomFieldFilter::only($this->custom);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
