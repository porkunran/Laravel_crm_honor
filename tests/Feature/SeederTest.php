<?php

use App\Models\LeadSource;
use App\Models\Locality;
use App\Models\MasterDataGroup;
use App\Models\MasterDataOption;
use Illuminate\Support\Facades\DB;

$tables = ['master_data_groups', 'master_data_options', 'lead_sources', 'localities'];

test('a release keeps every label, order, active flag and removal an admin changed', function () use ($tables) {
    $corridor = Locality::firstWhere('system_key', 'ecr');
    foreach ([[MasterDataOption::class, 'label'], [LeadSource::class, 'name'], [Locality::class, 'name']] as [$model, $name]) {
        [$changed, $removed] = $model::query()->whereNotNull('system_key')->orderByDesc('id')->limit(2)->get()->all();
        $changed->update([$name => 'Renamed by admin', 'is_active' => false] + ($model === Locality::class ? ['parent_id' => $corridor->id, 'aliases' => ['Other']] : ['sort_order' => 99]));
        $removed->delete();
    }
    $corridor->update(['name' => 'East Coast Road']);
    MasterDataOption::firstWhere('system_key', 'stage.won')->update(['label' => 'Booked', 'colour' => 'neutral', 'sort_order' => 50]);
    MasterDataGroup::firstWhere('key', 'objection')->update(['name' => 'What held them back']);
    $rows = fn () => collect($tables)->mapWithKeys(fn (string $table) => [$table => DB::table($table)->orderBy('id')->get()->map(fn (object $row) => (array) $row)->all()])->all();
    $before = $rows();

    $this->travel(1)->days();
    $this->seed();

    expect($rows())->toBe($before);
});

test('a release adds what is missing', function () {
    MasterDataOption::firstWhere('system_key', 'facing.east')->forceDelete();
    LeadSource::firstWhere('system_key', 'referral')->forceDelete();
    Locality::firstWhere('system_key', 'omr.padur')->forceDelete();

    $this->seed();

    expect(MasterDataOption::firstWhere('system_key', 'facing.east')?->label)->toBe('East')
        ->and(LeadSource::firstWhere('system_key', 'referral')?->name)->toBe('Referral')
        ->and(Locality::firstWhere('system_key', 'omr.padur')?->corridor->name)->toBe('OMR');
});

test('a row an admin added by hand first is taken over, not duplicated or changed', function () {
    foreach ([[LeadSource::class, 'referral'], [MasterDataOption::class, 'facing.east'], [Locality::class, 'omr.padur']] as [$model, $key]) {
        $row = $model::firstWhere('system_key', $key);
        $row->update(['system_key' => null, 'is_active' => false]);
        $count = $model::count();

        $this->seed();

        expect($model::count())->toBe($count)->and($row->fresh()->only('system_key', 'is_active'))->toBe(['system_key' => $key, 'is_active' => false]);
    }
});
