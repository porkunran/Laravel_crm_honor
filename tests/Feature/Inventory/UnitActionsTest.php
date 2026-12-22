<?php

use App\Actions\Bookings\CancelBooking;
use App\Actions\Inventory\AddUnits;
use App\Actions\Inventory\BlockUnit;
use App\Actions\Inventory\ChangePrices;
use App\Actions\Inventory\GenerateUnits;
use App\Actions\Inventory\ImportUnits;
use App\Actions\Inventory\ReleaseExpiredBlocks;
use App\Actions\Inventory\ReleaseUnit;
use App\Actions\Inventory\RemoveUnit;
use App\Actions\Inventory\RemoveUnitConfiguration;
use App\Actions\Inventory\SaveUnit;
use App\Actions\Inventory\SaveUnitConfiguration;
use App\Actions\Leads\CloseLead;
use App\Actions\Settings\UpdateSettings;
use App\Domain\Support\Settings;
use App\Enums\AlertKind;
use App\Enums\ProjectStatus;
use App\Enums\SystemStage;
use App\Enums\UnitStatus;
use App\Events\UnitConfigurationChanged;
use App\Exports\UnitTemplate;
use App\Models\Lead;
use App\Models\PriceList;
use App\Models\Project;
use App\Models\Unit;
use App\Models\UnitConfiguration;
use App\Notifications\LeadAlert;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    $this->admin = admin();
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->type = UnitConfiguration::factory()->create();
    $this->project = $this->type->project;
    $this->unit = fn (string $number = 'A101') => Unit::factory()->of($this->type)->create(['number' => $number]);
    $this->lead = fn () => Lead::factory()->ownedBy($this->priya)->create(['project_id' => $this->project->id]);
    $this->sheet = function (array ...$rows): UploadedFile {
        $export = new class($rows) implements FromArray
        {
            public function __construct(private array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }
        };

        return UploadedFile::fake()->createWithContent('units.xlsx', Excel::raw($export, ExcelType::XLSX));
    };
});

test('a unit type works out its price range and carpet rate, and keeps each rate', function () {
    Event::fake([UnitConfigurationChanged::class]);
    $data = ['bhk' => 2, 'property_type_id' => option('property_type.apartment')->id, 'carpet_min_sqft' => 760, 'saleable_min_sqft' => 960, 'saleable_max_sqft' => 1033, 'rate_per_saleable_sqft' => 4500.0];
    $type = app(SaveUnitConfiguration::class)->handle($this->project, null, $data, $this->admin);

    expect($type->only('price_min', 'price_max', 'carpet_max_sqft'))->toBe(['price_min' => 4_320_000, 'price_max' => 4_648_500, 'carpet_max_sqft' => 760])
        ->and($type->carpetRate())->toBe(5684)->and($type->name())->toBe('2 BHK')->and($type->priceLabel())->toBe('₹43.2 L – ₹46.5 L');

    app(SaveUnitConfiguration::class)->handle($this->project, $type, ['rate_per_saleable_sqft' => 4600.0] + $data, $this->admin);
    expect($type->prices()->orderBy('id')->pluck('rate_per_saleable_sqft')->all())->toBe(['4500.00', '4600.00']);
    Event::assertDispatchedTimes(UnitConfigurationChanged::class, 2);
});

test('units are generated for each tower, floor and flat, and never twice', function () {
    $three = UnitConfiguration::factory()->create(['project_id' => $this->project->id, 'bhk' => 3, 'saleable_min_sqft' => 1500, 'saleable_max_sqft' => 1500]);
    $generate = fn () => app(GenerateUnits::class)->handle($this->project, ['A', 'B'], 6, [1 => $this->type->id, 2 => $three->id], $this->admin);

    expect($generate())->toBe(['added' => 24, 'skipped' => 0])->and($generate())->toBe(['added' => 0, 'skipped' => 24]);

    $unit = $this->project->units()->where('number', 'B602')->sole();
    expect($unit->only('floor', 'saleable_sqft', 'unit_configuration_id'))->toBe(['floor' => 6, 'saleable_sqft' => 1500, 'unit_configuration_id' => $three->id])
        ->and($unit->tower->name)->toBe('B')->and($unit->price())->toBe(6_000_000)->and($this->project->towers()->pluck('floors')->all())->toBe([6, 6]);

    expect(fn () => app(GenerateUnits::class)->handle($this->project, [], 5, [1 => 999_999], $this->admin))->toThrow(ValidationException::class);
});

test('units come from the Excel template, and one bad row stops the whole file', function () {
    $headings = array_values(UnitTemplate::HEADINGS);
    $import = fn (array ...$rows) => app(ImportUnits::class)->handle($this->project, ($this->sheet)($headings, ...$rows), $this->admin);

    $result = $import(['A', 'A101', 1, '2 BHK', 1000, 800, 'Available'], ['A', '', 1, '2 BHK', 1000, 800, ''], ['A', 'A103', 1, '9 BHK', 1000, 800, ''], ['A', 'A104', 1, '2 bhk', 1000, 1200, 'Sold']);
    expect($result['added'])->toBe(0)->and($result['errors'])->toHaveCount(3)->and($result['errors'][0])->toContain('Row 3', 'unit number')
        ->and($result['errors'][1])->toContain('"9 BHK" is not a unit type')->and($result['errors'][2])->toContain('Carpet area', 'Status can only be Available')
        ->and($this->project->units()->count())->toBe(0);

    expect($import(['A', 'a 101', 1, '2 BHK', '', '', ''], ['', 'V7', '', '2BHK', 1050, 850, 'available']))->toMatchArray(['added' => 2, 'errors' => []])
        ->and($this->project->units()->orderBy('number')->pluck('number')->all())->toBe(['A101', 'V7'])->and($this->project->units()->where('number', 'A101')->value('saleable_sqft'))->toBe(1000);

    expect(fn () => app(ImportUnits::class)->handle($this->project, ($this->sheet)(['Name'], ['x']), $this->admin))->toThrow(ValidationException::class, 'first row must be');
    expect(fn () => $import())->toThrow(ValidationException::class, 'no units');
});

test('one unit is added, corrected and removed while it is available', function () {
    $data = ['number' => 'v 1', 'unit_configuration_id' => $this->type->id, 'carpet_sqft' => 800, 'saleable_sqft' => 1000];
    $unit = app(SaveUnit::class)->handle($this->project, null, $data, $this->admin);
    expect($unit->number)->toBe('V1');
    expect(fn () => app(SaveUnit::class)->handle($this->project, null, $data, $this->admin))->toThrow(ValidationException::class, 'already has a unit V1');

    app(SaveUnit::class)->handle($this->project, $unit, ['saleable_sqft' => 1050] + $data, $this->admin);
    expect($unit->fresh()->saleable_sqft)->toBe(1050);

    app(RemoveUnit::class)->handle($unit);
    expect($this->project->units()->count())->toBe(0);
    expect(app(SaveUnit::class)->handle($this->project, null, $data, $this->admin)->id)->toBe($unit->id);

    app(BlockUnit::class)->handle($unit, ($this->lead)(), $this->priya);
    expect(fn () => app(SaveUnit::class)->handle($this->project, $unit, $data, $this->admin))->toThrow(ValidationException::class, "can't be changed");
    expect(fn () => app(RemoveUnit::class)->handle($unit))->toThrow(ValidationException::class, "can't be removed");
    expect(fn () => app(RemoveUnitConfiguration::class)->handle($this->type))->toThrow(ValidationException::class, 'has units');
});

test('prices change together, are kept in the history and stay within limits', function () {
    $change = app(ChangePrices::class);
    expect($change->handle($this->project, [$this->type->id], 'percent', 5, $this->admin))->toBe(1)
        ->and($this->type->fresh()->only('rate_per_saleable_sqft', 'price_min'))->toBe(['rate_per_saleable_sqft' => '4200.00', 'price_min' => 4_200_000])
        ->and(PriceList::sole()->previous_rate)->toBe('4000.00');

    $change->handle($this->project, [$this->type->id], 'amount', -200, $this->admin);
    expect($this->type->fresh()->rate_per_saleable_sqft)->toBe('4000.00');
    expect(fn () => $change->handle($this->project, [$this->type->id], 'set', 100, $this->admin))->toThrow(ValidationException::class, '₹500 to ₹50,000');
    expect(fn () => $change->handle($this->project, [$this->type->id], 'set', 4000, $this->admin))->toThrow(ValidationException::class, 'changes nothing');
    expect(fn () => $change->handle($this->project, [UnitConfiguration::factory()->create()->id], 'percent', 5, $this->admin))->toThrow(ValidationException::class);
});

test('a block lasts 48 hours, then the unit is free and the executive is told', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 11:00'));
    $unit = ($this->unit)();
    $lead = ($this->lead)();
    app(BlockUnit::class)->handle($unit, $lead, $this->priya);
    expect($unit->fresh())->status->toBe(UnitStatus::Blocked)->blocked_until->format('d H:i')->toBe('23 11:00');
    expect(fn () => app(BlockUnit::class)->handle($unit, ($this->lead)(), $this->priya))->toThrow(ValidationException::class, 'already blocked');

    Notification::fake();
    $this->travel(47)->hours();
    expect(app(ReleaseExpiredBlocks::class)->handle())->toBe(0);
    $this->travel(1)->hours();
    expect(app(ReleaseExpiredBlocks::class)->handle())->toBe(1)->and(app(ReleaseExpiredBlocks::class)->handle())->toBe(0)
        ->and($unit->fresh()->only('status', 'blocked_for_lead_id', 'blocked_until'))->toBe(['status' => UnitStatus::Available, 'blocked_for_lead_id' => null, 'blocked_until' => null])
        ->and(timelineOf($lead))->toBe(['Unit blocked: A101', 'Unit no longer blocked: A101']);
    Notification::assertSentTo($this->priya, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::BlockEnded);
});

test('only a manager holds a unit for more than 48 hours', function () {
    $unit = ($this->unit)();
    $lead = ($this->lead)();
    $block = app(BlockUnit::class);
    $week = CarbonImmutable::now()->addWeek();

    expect(fn () => $block->handle($unit, $lead, $this->priya, $week))->toThrow(ValidationException::class, 'Ask your manager');
    $block->handle($unit, $lead, $this->priya);
    expect(fn () => $block->handle($unit, $lead, $this->priya))->toThrow(ValidationException::class, 'Ask your manager');
    $block->handle($unit, $lead, $this->manager, $week);
    expect($unit->fresh()->blocked_until->isSameDay($week))->toBeTrue();
    expect(fn () => $block->handle($unit, $lead, $this->manager, $week->addDay()))->toThrow(ValidationException::class, 'next 7 days');

    app(UpdateSettings::class)->handle(['units.manager_block_days' => 14] + app(Settings::class)->all(), admin());
    app(BlockUnit::class)->handle($unit, $lead, $this->manager, $week->addWeek());
    expect($unit->fresh()->blocked_until->isSameDay($week->addWeek()))->toBeTrue();
    expect(fn () => app(BlockUnit::class)->handle($unit, $lead, $this->manager, $week->addWeek()->addDay()))->toThrow(ValidationException::class, 'next 14 days');

    expect($this->priya->can('release', $unit->fresh()))->toBeTrue()->and(executive()->can('release', $unit->fresh()))->toBeFalse()->and($this->priya->can('extendBlock', $unit->fresh()))->toBeFalse()->and($this->manager->can('extendBlock', $unit->fresh()))->toBeTrue();
    app(ReleaseUnit::class)->handle($unit, $this->priya);
    expect(fn () => app(ReleaseUnit::class)->handle($unit, $this->priya))->toThrow(ValidationException::class, 'not blocked any more');
});

test('a unit is blocked only for a lead of its project, and freed when that lead closes', function () {
    $unit = ($this->unit)();
    expect(fn () => app(BlockUnit::class)->handle($unit, Lead::factory()->ownedBy($this->priya)->create(), $this->priya))->toThrow(ValidationException::class, 'another project');

    $lead = ($this->lead)();
    app(BlockUnit::class)->handle($unit, $lead, $this->priya);
    app(CloseLead::class)->handle($lead, SystemStage::Lost, ['reason_id' => option('lost_reason.location')->id], $this->priya);
    expect($unit->fresh()->status)->toBe(UnitStatus::Available);
});

test('sold out follows the units: a blocked unit still counts as free', function () {
    ($this->unit)('A101');
    $last = ($this->unit)('A102');
    book(($this->lead)(), ['unit_id' => $this->project->units()->where('number', 'A101')->value('id')]);
    app(BlockUnit::class)->handle($last, $lead = ($this->lead)(), $this->priya);
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Selling);

    $booking = book($lead, ['unit_id' => $last->id]);
    expect($this->project->fresh()->status)->toBe(ProjectStatus::SoldOut);

    app(CancelBooking::class)->handle($booking, ['reason' => 'Loan refused', 'refund_amount' => 0], $this->manager);
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Selling);
});

test('sales entered before the units exist are linked when the unit is added', function () {
    $booking = book(($this->lead)(), ['unit_label' => 'b 504']);
    expect($booking->unit_id)->toBeNull();

    app(AddUnits::class)->handle($this->project, [['number' => 'B504', 'tower' => 'B', 'floor' => 5, 'unit_configuration_id' => $this->type->id, 'carpet_sqft' => 800, 'saleable_sqft' => 1000]], $this->admin);
    expect($booking->fresh()->unit->only('number', 'status'))->toBe(['number' => 'B504', 'status' => UnitStatus::Booked]);
});

test('a closed project is read-only', function () {
    $this->project->update(['status' => ProjectStatus::Closed]);
    app(ChangePrices::class)->handle($this->project, [$this->type->id], 'percent', 5, $this->admin);
})->throws(ValidationException::class, 'is closed');

test('executives and managers read inventory; only admins change it', function () {
    $unit = ($this->unit)();

    foreach ([Project::class => $this->project, UnitConfiguration::class => $this->type, Unit::class => $unit] as $class => $record) {
        expect($this->priya->can('view', $record))->toBeTrue()->and($this->priya->can('update', $record))->toBeFalse()->and($this->manager->can('create', $class))->toBeFalse()->and($this->admin->can('update', $record))->toBeTrue();
    }
});
