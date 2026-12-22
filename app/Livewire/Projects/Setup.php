<?php

namespace App\Livewire\Projects;

use App\Actions\Inventory\GenerateUnits;
use App\Actions\Inventory\ImportUnits;
use App\Actions\Inventory\RemoveUnitConfiguration;
use App\Actions\Inventory\SaveUnit;
use App\Actions\Inventory\SaveUnitConfiguration;
use App\Actions\Projects\AddProjectMedia;
use App\Actions\Projects\RemoveProjectMedia;
use App\Actions\Projects\SavePaymentPlanTemplate;
use App\Actions\Projects\SaveProject;
use App\Domain\Bookings\PaymentPlan;
use App\Domain\Support\MasterData;
use App\Domain\Support\Money;
use App\Enums\CommissionType;
use App\Enums\LocalityType;
use App\Enums\MediaKind;
use App\Enums\ProjectStatus;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Locality;
use App\Models\Project;
use App\Models\UnitConfiguration;
use App\Models\User;
use App\Rules\ProjectRules;
use App\Rules\UnitRules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Adds a project in four steps, saved as a draft along the way. The same steps change it later. */
class Setup extends Component
{
    use WithActor, WithFileUploads, WithFormFeedback;

    public const STEPS = [1 => 'Details', 2 => 'Types', 3 => 'Units', 4 => 'Review'];

    public const DETAILS = ['name', 'locality_id', 'address', 'status', 'possession_on', 'rera_number', 'commission_type', 'commission_value', 'team_ids'];

    public const TYPE = ['bhk', 'property_type_id', 'facing_id', 'saleable_min_sqft', 'saleable_max_sqft', 'carpet_min_sqft', 'carpet_max_sqft', 'rate_per_saleable_sqft', 'planned_units'];

    public const LABELS = [
        'name' => 'Project name', 'locality_id' => 'Location', 'address' => 'Address', 'status' => 'Status', 'possession_on' => 'Possession', 'rera_number' => 'RERA number', 'commission_type' => 'Broker commission', 'commission_value' => 'Commission',
        'photos' => 'Photos', 'brochure' => 'Brochure', 'bhk' => 'Bedrooms', 'property_type_id' => 'Property', 'facing_id' => 'Facing', 'saleable_min_sqft' => 'Saleable area from', 'saleable_max_sqft' => 'Saleable area to', 'carpet_min_sqft' => 'Carpet area from', 'carpet_max_sqft' => 'Carpet area to',
        'rate_per_saleable_sqft' => 'Rate', 'planned_units' => 'Units of this type', 'towers' => 'Towers', 'floors' => 'Floors', 'flats' => 'Flats per floor', 'file' => 'Excel file', 'number' => 'Unit number', 'tower' => 'Tower', 'floor' => 'Floor', 'unit_configuration_id' => 'Unit type', 'saleable_sqft' => 'Saleable area', 'carpet_sqft' => 'Carpet area',
    ];

    #[Locked]
    public ?int $projectId = null;

    #[Url(except: 1)]
    public int $step = 1;

    // Details
    public string $name = '';

    public ?int $locality_id = null;

    public string $address = '';

    public string $status = 'selling';

    public ?string $possession_on = null;

    public string $rera_number = '';

    public string $commission_type = '';

    public string $commission_value = '';

    /** @var list<int|string> */
    public array $team_ids = [];

    /** @var array<int, mixed> */
    public array $photos = [];

    public mixed $brochure = null;

    // One unit type at a time
    public bool $typeOpen = false;

    #[Locked]
    public ?int $typeId = null;

    public string $bhk = '';

    public string $property_type_id = '';

    public string $facing_id = '';

    public string $saleable_min_sqft = '';

    public string $saleable_max_sqft = '';

    public string $carpet_min_sqft = '';

    public string $carpet_max_sqft = '';

    public string $rate_per_saleable_sqft = '';

    public string $planned_units = '';

    // Units
    public string $method = 'generate';

    public string $towers = '';

    public string $floors = '';

    public string $flats = '';

    /** @var array<int, int|string> flat position => unit type */
    public array $positions = [];

    public mixed $file = null;

    /** @var list<string> */
    #[Locked]
    public array $fileErrors = [];

    public string $number = '';

    public string $tower = '';

    public string $floor = '';

    public string $unit_configuration_id = '';

    public string $saleable_sqft = '';

    public string $carpet_sqft = '';

    /** @var list<array{title: string, percent: string, days: string}> */
    public array $plan = [];

    public bool $planOpen = false;

    public function mount(MasterData $masterData, ?Project $project = null): void
    {
        if ($project?->exists) {
            $this->authorize('update', $project);
            $this->projectId = $project->id;
            $this->fillDetails($project);
        } else {
            $this->authorize('create', Project::class);
            $this->step = 1;
        }

        $this->step = array_key_exists($this->step, self::STEPS) ? $this->step : 1;
        $this->property_type_id = (string) $masterData->option('property_type.apartment')->id;
        $this->typeOpen = $project?->configurations()->doesntExist() ?? true;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['name', 'locality_id', 'address', 'possession_on', 'rera_number', 'commission_value'], true)) {
            $this->validateOnly($property, ProjectRules::rules($this->project(), $this->all()), ProjectRules::messages());
        } elseif (in_array($property, self::TYPE, true)) {
            $this->validateOnly($property, UnitRules::configuration($this->all()), UnitRules::configurationMessages());
        } elseif ($property === 'flats') {
            $first = $this->project()?->configurations()->value('id');
            $this->positions = array_fill(1, max(0, min(40, (int) $this->flats)), '') ?: [];
            $this->positions = array_map(fn () => (string) $first, $this->positions);
        } elseif ($property === 'unit_configuration_id' && $type = $this->project()?->configurations()->find((int) $this->unit_configuration_id)) {
            $this->saleable_sqft = (string) $type->saleable_min_sqft;
            $this->carpet_sqft = (string) $type->carpet_min_sqft;
        } elseif ($property === 'file') {
            $this->fileErrors = [];
        }
    }

    public function go(int $step): void
    {
        if ($this->projectId && array_key_exists($step, self::STEPS)) {
            $this->step = $step;
            $this->clearFormFeedback();
        }
    }

    public function saveDetails(SaveProject $save, AddProjectMedia $addMedia, bool $leave = false): void
    {
        $project = $this->guard(creating: true);

        $project = $this->submit(function () use ($project, $save, $addMedia) {
            $data = $this->validate(ProjectRules::rules($project, $this->all()) + [
                'photos' => ['array', 'max:10'],
                'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
                'brochure' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            ], ProjectRules::messages() + ['photos.max' => 'Add up to 10 photos at a time', 'photos.*.*' => 'Choose JPG, PNG or WebP photos under 10 MB', 'brochure.*' => 'Choose a PDF under 10 MB']);

            $type = CommissionType::tryFrom($data['commission_type']);
            $data['commission_type'] = $type?->value;
            $data['commission_value'] = match ($type) {
                CommissionType::Percent => (float) $data['commission_value'],
                CommissionType::Fixed => Money::parse($data['commission_value']),
                default => null,
            };
            $data['address'] = $data['address'] ?: null;
            $data['rera_number'] = $data['rera_number'] ?: null;

            $saved = $save->handle($project, $data + ($project ? [] : ['is_draft' => true]));

            foreach ($this->photos as $photo) {
                $addMedia->handle($saved, MediaKind::Photo, $photo, $this->actor());
            }

            if ($this->brochure instanceof UploadedFile) {
                $addMedia->handle($saved, MediaKind::Brochure, $this->brochure, $this->actor());
            }

            return $saved;
        });

        $isNew = $this->projectId === null;
        $this->reset('photos', 'brochure');

        if ($leave) {
            session()->flash('snackbar', $project->is_draft ? 'Draft saved. Continue from Projects any time.' : 'Changes saved');
            $this->redirectRoute($project->is_draft ? 'projects' : 'projects.show', $project->is_draft ? [] : $project);
        } elseif ($isNew) {
            $this->redirectRoute('projects.setup', ['project' => $project, 'step' => 2]);
        } else {
            $this->step = 2;
            $this->notify('Details saved');
        }
    }

    public function removeMedia(int $id, RemoveProjectMedia $action): void
    {
        $media = $this->guard()->media()->findOrFail($id);
        $this->authorize('delete', $media);
        $action->handle($media);
    }

    public function newType(): void
    {
        $this->guard();
        $this->reset('typeId', 'bhk', 'facing_id', 'saleable_min_sqft', 'saleable_max_sqft', 'carpet_min_sqft', 'carpet_max_sqft', 'rate_per_saleable_sqft', 'planned_units');
        $this->clearFormFeedback();
        $this->typeOpen = true;
    }

    public function editType(int $id): void
    {
        $type = $this->guard()->configurations()->findOrFail($id);
        $this->newType();
        $this->typeId = $type->id;

        foreach (self::TYPE as $field) {
            $this->{$field} = (string) $type->{$field};
        }

        $this->rate_per_saleable_sqft = (string) (float) $type->rate_per_saleable_sqft;
    }

    public function saveType(SaveUnitConfiguration $action): void
    {
        $project = $this->guard();
        $type = $this->typeId ? $project->configurations()->findOrFail($this->typeId) : null;

        $this->submit(function () use ($project, $type, $action) {
            $data = $this->validate(UnitRules::configuration($this->all()), UnitRules::configurationMessages());

            return $action->handle($project, $type, [
                'bhk' => (int) $data['bhk'], 'property_type_id' => (int) $data['property_type_id'], 'facing_id' => (int) $data['facing_id'] ?: null,
                'saleable_min_sqft' => (int) $data['saleable_min_sqft'], 'saleable_max_sqft' => (int) $data['saleable_max_sqft'] ?: null, 'carpet_min_sqft' => (int) $data['carpet_min_sqft'], 'carpet_max_sqft' => (int) $data['carpet_max_sqft'] ?: null,
                'rate_per_saleable_sqft' => (float) $data['rate_per_saleable_sqft'], 'planned_units' => (int) $data['planned_units'] ?: null,
            ], $this->actor());
        });

        $this->newType();
        $this->typeOpen = false;
        $this->notify('Unit type saved');
    }

    public function removeType(int $id, RemoveUnitConfiguration $action): void
    {
        $type = $this->guard()->configurations()->findOrFail($id);
        $this->attempt(fn () => $action->handle($type), "{$type->name()} removed");
    }

    public function generate(GenerateUnits $action): void
    {
        $project = $this->guard();

        $result = $this->submit(function () use ($project, $action) {
            $this->validate([
                'towers' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9 ,]*$/'], 'floors' => ['required', 'integer', 'between:1,100'], 'flats' => ['required', 'integer', 'between:1,40'], 'positions.*' => ['required', 'integer'],
            ], ['towers.*' => 'Write tower names separated by commas, such as A, B', 'floors.*' => 'Enter floors from 1 to 100', 'flats.*' => 'Enter flats per floor from 1 to 40', 'positions.*' => 'Choose a unit type for every flat on the floor']);

            return $action->handle($project, $this->towerNames(), (int) $this->floors, array_map(intval(...), $this->positions), $this->actor());
        });

        $this->notify($this->outcome($result), $result['added'] ? 'success' : 'warning');
        $this->reset('towers', 'floors', 'flats', 'positions');
    }

    public function import(ImportUnits $action): void
    {
        $project = $this->guard();

        $result = $this->submit(function () use ($project, $action) {
            $this->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240']], ['file.*' => 'Choose an Excel file (.xlsx) under 10 MB']);

            return $action->handle($project, $this->file, $this->actor());
        });

        $this->fileErrors = $result['errors'];
        $this->reset('file');

        if (! $result['errors']) {
            $this->notify($this->outcome($result), $result['added'] ? 'success' : 'warning');
        }
    }

    public function addUnit(SaveUnit $action): void
    {
        $project = $this->guard();

        $unit = $this->submit(function () use ($project, $action) {
            $data = $this->validate(UnitRules::rules($project), UnitRules::messages());

            return $action->handle($project, null, ['number' => $data['number'], 'tower' => $data['tower'], 'floor' => (int) $data['floor'], 'unit_configuration_id' => (int) $data['unit_configuration_id'], 'saleable_sqft' => (int) $data['saleable_sqft'], 'carpet_sqft' => (int) $data['carpet_sqft']], $this->actor());
        });

        $this->reset('number');
        $this->notify("Unit {$unit->number} added");
    }

    public function editPlan(): void
    {
        $this->plan = array_map(fn (array $line) => ['title' => $line['title'], 'percent' => (string) $line['percent'], 'days' => (string) $line['days']], PaymentPlan::templateFor($this->guard()));
        $this->clearFormFeedback();
        $this->planOpen = true;
    }

    public function addStage(): void
    {
        $this->plan[] = ['title' => '', 'percent' => '', 'days' => ''];
    }

    public function removeStage(int $index): void
    {
        unset($this->plan[$index]);
        $this->plan = array_values($this->plan);
    }

    public function savePlan(SavePaymentPlanTemplate $action): void
    {
        $project = $this->guard();
        $this->submit(fn () => $action->handle($project, array_values($this->validate(ProjectRules::plan(), ProjectRules::messages() + ['plan.required' => 'Add at least one stage'])['plan']), $this->actor()));

        $this->planOpen = false;
        $this->notify('Payment plan saved');
    }

    /** Takes the project out of draft, so leads can be added to it. */
    public function publish(SaveProject $save): void
    {
        $project = $this->guard();
        $save->handle($project, ['name' => $project->name, 'locality_id' => $project->locality_id, 'status' => $project->status->value, 'is_draft' => false]);

        session()->flash('snackbar', "{$project->name} is ready for leads");
        $this->redirectRoute('projects.show', $project);
    }

    public function render(MasterData $masterData): View
    {
        $project = $this->guard(creating: true);
        $project?->load(['configurations' => fn ($query) => $query->with('propertyType')->withCount('units'), 'media', 'locality'])->loadCount(['units', 'towers']);

        return view('livewire.projects.setup', [
            'project' => $project,
            'localities' => $this->step === 1 ? Locality::query()->where('type', LocalityType::Locality)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : [],
            'people' => $this->step === 1 ? User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : [],
            'statuses' => ProjectStatus::choices() + ($project ? [$project->status->value => $project->status->label()] : []),
            'propertyTypes' => $masterData->labels('property_type'),
            'facings' => $masterData->labels('facing'),
            'typeNames' => $project?->configurations->mapWithKeys(fn (UnitConfiguration $type) => [$type->id => $type->name().' · '.$type->sizeLabel()])->all() ?? [],
            'preview' => $this->preview(),
            'example' => $this->example(),
            'template' => $project ? PaymentPlan::templateFor($project) : [],
        ])->title($project ? "Set up {$project->name}" : 'Add project');
    }

    /** "₹43.2 L – ₹46.5 L · carpet rate ₹5,684 / sq ft" while the form is being filled. */
    private function preview(): ?string
    {
        [$from, $to, $carpet, $rate] = [(int) $this->saleable_min_sqft, (int) $this->saleable_max_sqft ?: (int) $this->saleable_min_sqft, (int) $this->carpet_min_sqft, (float) $this->rate_per_saleable_sqft];

        if ($from < 100 || $rate < 500 || $to < $from) {
            return null;
        }

        ['price_min' => $low, 'price_max' => $high] = SaveUnitConfiguration::prices($from, $to, $rate);

        return 'Price '.($low === $high ? '' : 'range ').Money::short($low).($low === $high ? '' : ' – '.Money::short($high))
            .($carpet >= 100 && $carpet <= $from ? ' · carpet rate '.Money::full((int) round($rate * $from / $carpet)).' / sq ft' : '');
    }

    private function example(): ?string
    {
        [$floors, $flats] = [(int) $this->floors, (int) $this->flats];

        if ($floors < 1 || $flats < 1 || $floors > 100 || $flats > 40) {
            return null;
        }

        $towers = $this->towerNames() ?: [''];

        return count($towers) * $floors * $flats.' units: '.GenerateUnits::number($towers[0], 1, 1).' to '.GenerateUnits::number($towers[count($towers) - 1], $floors, $flats);
    }

    /** @return list<string> */
    private function towerNames(): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), explode(',', $this->towers)), fn (string $name) => $name !== '')));
    }

    /** @param  array{added: int, skipped: int}  $result */
    private function outcome(array $result): string
    {
        return "{$result['added']} units added".($result['skipped'] ? ", {$result['skipped']} already there" : '');
    }

    private function fillDetails(Project $project): void
    {
        $this->name = $project->name;
        $this->locality_id = $project->locality_id;
        $this->address = (string) $project->address;
        $this->status = $project->status->value;
        $this->possession_on = $project->possession_on?->toDateString();
        $this->rera_number = (string) $project->rera_number;
        $this->commission_type = $project->commission_type->value ?? '';
        $this->commission_value = $project->commission_value === null ? '' : (string) (float) $project->commission_value;
        $this->team_ids = array_values(array_map(strval(...), $project->team->modelKeys()));
    }

    private function project(): ?Project
    {
        return $this->projectId ? Project::findOrFail($this->projectId) : null;
    }

    /** @return ($creating is true ? Project|null : Project) */
    private function guard(bool $creating = false): ?Project
    {
        $project = $this->project();
        abort_if(! $project && ! $creating, 404);
        $project ? $this->authorize('update', $project) : $this->authorize('create', Project::class);

        return $project;
    }
}
