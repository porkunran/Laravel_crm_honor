<?php

use App\Actions\Matches\UpdateMatch;
use App\Domain\Support\MasterData;
use App\Enums\MatchStatus;
use App\Enums\MediaKind;
use App\Enums\UnitStatus;
use App\Exports\UnitTemplate;
use App\Livewire\Leads\StageSheet;
use App\Livewire\Projects\Index;
use App\Livewire\Projects\Matches;
use App\Livewire\Projects\PriceSheet;
use App\Livewire\Projects\Setup;
use App\Livewire\Projects\Show;
use App\Livewire\Projects\UnitSheet;
use App\Models\Booking;
use App\Models\Lead;
use App\Models\Locality;
use App\Models\Project;
use App\Models\ProjectMatch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->admin = admin();
});

test('a project is added step by step: details, a unit type, generated units, then opened for leads', function () {
    Storage::fake('local');
    $this->actingAs($this->admin);

    Livewire::test(Setup::class)->call('saveDetails')->assertHasErrors(['name', 'locality_id'])
        ->set(['name' => 'Skyline OMR', 'locality_id' => Locality::firstWhere('name', 'Perungudi')->id, 'commission_type' => 'percent', 'commission_value' => '25', 'team_ids' => [(string) $this->priya->id]])
        ->call('saveDetails')->assertHasErrors('commission_value')
        ->set(['commission_value' => '2', 'possession_on' => '2027-06-30', 'photos' => [UploadedFile::fake()->image('front.jpg')], 'brochure' => UploadedFile::fake()->create('skyline.pdf', 100, 'application/pdf')])
        ->call('saveDetails')->assertHasNoErrors()->assertRedirect(route('projects.setup', ['project' => Project::sole(), 'step' => 2]));

    $project = Project::sole();
    expect($project->is_draft)->toBeTrue()->and($project->team->modelKeys())->toBe([$this->priya->id])->and($project->media->pluck('kind')->all())->toBe([MediaKind::Photo, MediaKind::Brochure]);

    $setup = Livewire::withQueryParams(['step' => 2])->test(Setup::class, ['project' => $project])
        ->set(['bhk' => '2', 'saleable_min_sqft' => '960', 'saleable_max_sqft' => '1033', 'carpet_min_sqft' => '760', 'carpet_max_sqft' => '818', 'rate_per_saleable_sqft' => '4500'])
        ->assertSee('₹43.2 L – ₹46.5 L')->assertSee('₹5,684 / sq ft')->call('saveType')->assertHasNoErrors();
    $type = $project->configurations()->sole();

    $setup->call('go', 3)->set(['towers' => 'A, B', 'floors' => '6'])->set('flats', '6')->assertSet('positions.6', (string) $type->id)->assertSee('72 units: A101 to B606')
        ->call('generate')->assertHasNoErrors()->assertDispatched('snackbar', message: '72 units added', type: 'success');
    $setup->set('unit_configuration_id', (string) $type->id)->assertSet('saleable_sqft', '960')->set('number', 'P1')->call('addUnit')->assertHasNoErrors()->set('number', 'P1')->call('addUnit')->assertHasErrors('number');
    $setup->call('go', 4)->call('publish')->assertRedirect(route('projects.show', $project));

    expect($project->fresh()->is_draft)->toBeFalse()->and($project->units()->count())->toBe(73);
});

test('units are uploaded from Excel, and a file with mistakes adds nothing', function () {
    $project = projectWithUnits();
    $csv = fn (string $row) => UploadedFile::fake()->createWithContent('units.csv', implode(',', (new UnitTemplate($project))->headings())."\n{$row}\n");
    $type = $project->configurations()->sole();

    $setup = Livewire::actingAs($this->admin)->test(Setup::class, ['project' => $project])->set(['step' => 3, 'method' => 'excel'])->call('import')->assertHasErrors('file');
    $setup->set('file', $csv('A,1,,wrong,,,'))->call('import')->assertSee('Nothing was added');
    expect($project->units()->count())->toBe(0);
});

test('unit types and files are changed and removed, but not a type that has units', function () {
    Storage::fake('local');
    $project = projectWithUnits('A101');
    $type = $project->configurations()->sole();
    $setup = Livewire::actingAs($this->admin)->test(Setup::class, ['project' => $project])->set('step', 2);

    $setup->call('editType', $type->id)->assertSet('saleable_min_sqft', (string) $type->saleable_min_sqft)->set('rate_per_saleable_sqft', '5000')->call('saveType')->assertHasNoErrors()->call('removeType', $type->id);
    expect($type->fresh())->deleted_at->toBeNull()->and((float) $type->fresh()->rate_per_saleable_sqft)->toBe(5000.0);

    $setup->set(['step' => 1, 'brochure' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->call('saveDetails')->call('removeMedia', $project->media()->sole()->id);
    expect($project->media()->count())->toBe(0);
});

test('the payment plan of a project must add up to 100%', function () {
    $project = projectWithUnits();
    Livewire::actingAs($this->admin)->test(Setup::class, ['project' => $project])->call('editPlan')
        ->set('plan', [['title' => 'Booking', 'percent' => '10', 'days' => '0']])->call('savePlan')->assertHasErrors('plan')
        ->call('addStage')->set('plan.1', ['title' => 'Handover', 'percent' => '90', 'days' => ''])->call('savePlan')->assertHasNoErrors();

    expect($project->fresh()->payment_plan[1])->toEqual(['title' => 'Handover', 'percent' => 90, 'days' => null]);
});

test('only admins set up projects, and drafts stay out of sight', function () {
    $project = projectWithUnits();
    $project->update(['is_draft' => true]);

    foreach ([$this->priya, $this->manager] as $person) {
        $this->actingAs($person);
        Livewire::test(Setup::class)->assertForbidden();
        Livewire::test(Setup::class, ['project' => $project])->assertForbidden();
        Livewire::test(Show::class, ['project' => $project])->assertNotFound();
        Livewire::test(Index::class)->assertDontSee($project->name)->assertDontSee('Add project');
        Livewire::test(PriceSheet::class)->dispatch('open-prices', project: $project->id)->assertForbidden();
    }

    // Losing the right half way stops the next save.
    $setup = Livewire::actingAs($this->admin)->test(Setup::class, ['project' => $project]);
    $this->actingAs($this->priya);
    foreach (['saveDetails', 'saveType', 'generate', 'import', 'addUnit', 'savePlan', 'publish'] as $method) {
        (clone $setup)->call($method)->assertForbidden();
    }
});

test('prices change together, with the new rate shown first', function () {
    $project = projectWithUnits('A101');
    $type = $project->configurations()->sole();

    Livewire::actingAs($this->admin)->test(PriceSheet::class)->dispatch('open-prices', project: $project->id)->call('save')->assertHasErrors('value')
        ->set('value', '10')->assertSee('4,400')->call('save')->assertHasNoErrors()->assertDispatched('project-updated');
    expect((float) $type->fresh()->rate_per_saleable_sqft)->toBe(4400.0);
});

test('the project page shows units, enquiries by stage and only the viewer\'s own leads', function () {
    $project = projectWithUnits('A101', 'A102');
    $mine = Lead::factory()->ownedBy($this->priya)->create(['project_id' => $project->id]);
    $other = Lead::factory()->ownedBy(executive())->create(['project_id' => $project->id]);

    $page = Livewire::actingAs($this->priya)->test(Show::class, ['project' => $project])->assertSee('2 left')->assertViewHas('enquiryCount', 1)
        ->set('tab', 'units')->assertSee('A101')->set('status', 'booked')->assertSee('No units here')
        ->set('tab', 'enquiries')->assertSee($mine->customer->name)->assertDontSee($other->customer->name)->call('choose', 'lost')->assertSee('No enquiries here')
        ->call('chooseStage', $mine->stage_id)->assertSee($mine->customer->name);
    expect($page->get('show'))->toBe('any');
});

test('a unit is blocked for a lead, held longer by a manager, released, and refused to strangers', function () {
    $project = projectWithUnits('A101');
    $unit = $project->units()->sole();
    $lead = Lead::factory()->ownedBy($this->priya)->create(['project_id' => $project->id]);

    $sheet = Livewire::actingAs($this->priya)->test(UnitSheet::class)->dispatch('open-unit', unit: $unit->id)->assertSee('₹40,00,000')
        ->call('start', 'block')->call('save')->assertHasErrors('lead_id')->set('lead_id', $lead->id)->call('save')->assertHasNoErrors()->assertDispatched('project-updated');
    expect($unit->fresh())->status->toBe(UnitStatus::Blocked)->blocked_for_lead_id->toBe($lead->id);
    $sheet->dispatch('open-unit', unit: $unit->id)->call('start', 'hold')->assertForbidden();

    Livewire::actingAs($this->manager)->test(UnitSheet::class)->dispatch('open-unit', unit: $unit->id)->call('start', 'hold')->assertSet('until_date', today()->addDays(7)->toDateString())->set('until_date', today()->addDays(8)->toDateString())->call('save')->assertHasErrors()->set('until_date', today()->addDays(6)->toDateString())->call('save')->assertHasNoErrors();
    expect($unit->fresh()->blocked_until->isAfter(now()->addDays(5)))->toBeTrue();

    $stranger = executive();
    Livewire::actingAs($stranger)->test(UnitSheet::class)->dispatch('open-unit', unit: $unit->id)->assertDontSee($lead->customer->name)->call('release')->assertForbidden();
    Livewire::actingAs($stranger)->test(UnitSheet::class)->dispatch('open-unit', unit: $unit->id)->call('bookHeld')->assertForbidden();

    Livewire::actingAs($this->priya)->test(UnitSheet::class)->dispatch('open-unit', unit: $unit->id)->call('bookHeld')->assertDispatched('open-stage', lead: $lead->id, stage: option('stage.won')->id, unit: $unit->id)
        ->dispatch('open-unit', unit: $unit->id)->call('release');
    expect($unit->fresh()->status)->toBe(UnitStatus::Available);
    Livewire::actingAs($stranger)->test(UnitSheet::class)->dispatch('open-unit', unit: $unit->id)->call('start', 'block')->set('lead_id', $lead->id)->call('save')->assertForbidden();
});

test('admins correct and remove a unit; executives cannot', function () {
    $unit = projectWithUnits('A101')->units()->sole();
    Livewire::actingAs($this->admin)->test(UnitSheet::class)->dispatch('open-unit', unit: $unit->id)->call('start', 'edit')->set('number', 'a-105')->call('save')->assertHasNoErrors();
    expect($unit->fresh()->number)->toBe('A-105');

    $sheet = Livewire::actingAs($this->priya)->test(UnitSheet::class)->dispatch('open-unit', unit: $unit->id);
    (clone $sheet)->call('start', 'edit')->assertForbidden();
    (clone $sheet)->call('remove')->assertForbidden();

    Livewire::actingAs($this->admin)->test(UnitSheet::class)->dispatch('open-unit', unit: $unit->id)->call('remove');
    expect($unit->fresh()->trashed())->toBeTrue();
});

test('booking from the unit grid fills in the unit and its price; a taken unit is refused with a reason', function () {
    $project = projectWithUnits('A101', 'A102');
    [$unit, $free] = $project->units()->orderBy('number')->get()->all();
    [$first, $second] = Lead::factory()->count(2)->ownedBy($this->priya)->create(['project_id' => $project->id])->all();
    $open = fn (Lead $lead) => Livewire::actingAs($this->priya)->test(StageSheet::class)->dispatch('open-stage', lead: $lead->id, stage: option('stage.won')->id, unit: $unit->id)
        ->assertSet('unit_id', $unit->id)->assertSet('agreement_value', '4000000')->set('booking_amount', '2 L');

    // Both forms are open on the same unit before either is saved.
    [$one, $two] = [$open($first), $open($second)];
    $one->set(['co_applicant' => 'Meena', 'payment_mode_id' => (string) option('payment_mode.upi')->id])->call('save')->assertHasNoErrors();
    $two->call('save')->assertHasErrors('unit_id')->assertSee('A101');
    $two->set('unit_id', null)->call('save')->assertHasErrors('unit_id')->set('unit_id', $free->id)->call('save')->assertHasNoErrors();

    expect(Booking::pluck('unit_label')->all())->toBe(['A101', 'A102'])->and(Booking::first()->applicants->pluck('name')->last())->toBe('Meena')->and($unit->fresh()->status)->toBe(UnitStatus::Booked);
});

test('matches are contacted, dismissed with a reason or made into a lead, by whoever works the customer', function () {
    $project = projectWithUnits('A101');
    $match = function () use ($project) {
        $lead = Lead::factory()->ownedBy($this->priya)->lost()->create();

        return ProjectMatch::create(['requirement_id' => $lead->requirement()->firstOrCreate(['customer_id' => $lead->customer_id])->id, 'customer_id' => $lead->customer_id, 'project_id' => $project->id, 'unit_configuration_id' => $project->configurations()->value('id'), 'score' => 82, 'criteria' => ['location' => 'yes', 'budget' => 'partly', 'bhk' => 'no']]);
    };
    [$a, $b] = [$match(), $match()];

    $stranger = Livewire::actingAs(executive())->test(Matches::class, ['projectId' => $project->id])->assertDontSee($a->customer->name);
    foreach (['convert', 'askReason'] as $method) {
        (clone $stranger)->call($method, $a->id)->assertForbidden();
    }

    $page = Livewire::actingAs($this->priya)->test(Matches::class, ['projectId' => $project->id])->assertSee($a->customer->name)->assertSee('82')->assertSee('2 not contacted yet');
    Mail::fake();
    $page->call('sendToAll')->assertDispatched('snackbar');
    ProjectMatch::query()->update(['status' => MatchStatus::New, 'contacted_at' => null]);
    $page->call('askReason', $b->id)->call('save')->assertHasErrors('reason_id')->set('reason_id', (string) app(MasterData::class)->choices('dismiss_reason')->first()->id)->call('save')->assertHasNoErrors();
    app(UpdateMatch::class)->contacted($a, $this->priya);
    $page->call('choose', 'contacted')->assertSee($a->customer->name)->call('convert', $a->id)->assertRedirect();

    expect($b->fresh()->status)->toBe(MatchStatus::Dismissed)->and($a->fresh()->status)->toBe(MatchStatus::Converted)->and(Lead::find($a->fresh()->converted_lead_id)->project_id)->toBe($project->id);
});
