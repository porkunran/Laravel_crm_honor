<?php

use App\Domain\Matching\MatchResult;
use App\Domain\Matching\MatchRules;
use App\Domain\Matching\MatchScorer;
use App\Enums\LocalityType;
use App\Models\CustomerRequirement;
use App\Models\Locality;
use App\Models\MasterDataOption;
use App\Models\Project;
use App\Models\UnitConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/** OMR (1) with Navalur (2) and Siruseri (3); GST Road (4) with Tambaram (5). */
function place(int $id): Locality
{
    $corridor = [1 => null, 2 => 1, 3 => 1, 4 => null, 5 => 4][$id];

    return (new Locality)->forceFill(['id' => $id, 'parent_id' => $corridor, 'type' => $corridor ? LocalityType::Locality : LocalityType::Corridor]);
}

/**
 * Scores one customer against a 2 BHK in Navalur: 1,000–1,100 sq ft at ₹4,000, ₹40–44 L, possession June 2027.
 *
 * @param  array<string, mixed>  $need
 * @param  list<int>  $places
 * @param  array<string, mixed>  $offer
 */
function fit(array $need, array $places = [], ?int $months = null, array $offer = [], ?int $place = 2, ?string $possession = '2027-06-01', MatchRules $rules = new MatchRules): MatchResult
{
    $requirement = (new CustomerRequirement)->forceFill($need + ['updated_at' => '2027-01-01 10:00:00'])
        ->setRelation('localities', new Collection(array_map(place(...), $places)))
        ->setRelation('timeline', $months === null ? null : (new MasterDataOption)->forceFill(['meta' => ['months' => $months]]));
    $project = (new Project)->forceFill(['possession_on' => $possession ? CarbonImmutable::parse($possession) : null])->setRelation('locality', $place ? place($place) : null);
    $type = (new UnitConfiguration)->forceFill($offer + ['bhk' => 2, 'saleable_min_sqft' => 1000, 'saleable_max_sqft' => 1100, 'rate_per_saleable_sqft' => 4000, 'price_min' => 4_000_000, 'price_max' => 4_400_000])->setRelation('project', $project);

    return (new MatchScorer($rules))->score($requirement, $type);
}

test('a customer who fits on everything scores 100, one who told us nothing scores 0', function () {
    $all = fit(['budget_min' => 4_000_000, 'budget_max' => 4_500_000, 'bhk' => 2, 'rate_max' => 4000, 'area_min_sqft' => 1000, 'area_max_sqft' => 1100], [2], 6);
    expect($all->score)->toBe(100)->and(array_unique($all->criteria))->toBe(['location' => 'yes']);

    $none = fit([]);
    expect($none->score)->toBe(0)->and(array_count_values($none->criteria))->toBe(['unknown' => 6]);
});

test('location: same place or whole corridor 30, another place on the corridor 15, elsewhere 0', function (array $places, ?int $project, string $fit, int $score) {
    $result = fit([], $places, place: $project);
    expect($result->criteria['location'])->toBe($fit)->and($result->score)->toBe($score);
})->with([
    'same place' => [[2], 2, 'yes', 30],
    'the whole corridor' => [[1], 2, 'yes', 30],
    'one of several places' => [[5, 2], 2, 'yes', 30],
    'another place on the corridor' => [[3], 2, 'partly', 15],
    'project set to the corridor itself' => [[3], 1, 'partly', 15],
    'other corridor' => [[4], 2, 'no', 0],
    'place on another corridor' => [[5], 2, 'no', 0],
    'project without a place' => [[2], null, 'unknown', 0],
]);

test('budget: inside 25, up to 10% over the limit or far below it 13, more than that 0', function (?int $min, ?int $max, string $fit, int $score) {
    $result = fit(['budget_min' => $min, 'budget_max' => $max]);
    expect($result->criteria['budget'])->toBe($fit)->and($result->score)->toBe($score);
})->with([
    'cheapest unit exactly at the maximum' => [null, 4_000_000, 'yes', 25],
    'a rupee below the cheapest unit' => [null, 3_999_999, 'partly', 13],
    'exactly 10% over' => [null, 3_636_364, 'partly', 13],
    'just more than 10% over' => [null, 3_636_363, 'no', 0],
    'only a minimum, prices above it' => [3_000_000, null, 'yes', 25],
    'dearest unit exactly 10% below the minimum' => [4_888_888, null, 'yes', 25],
    'dearest unit more than 10% below the minimum' => [4_888_889, 6_000_000, 'partly', 13],
    'nothing given' => [null, null, 'unknown', 0],
]);

test('bedrooms: same 20, one more or less 10, two apart 0; 4 means four or more', function (?int $wanted, int $offered, string $fit, int $score) {
    $result = fit(['bhk' => $wanted], offer: ['bhk' => $offered]);
    expect($result->criteria['bhk'])->toBe($fit)->and($result->score)->toBe($score);
})->with([[2, 2, 'yes', 20], [1, 2, 'partly', 10], [3, 2, 'partly', 10], [4, 2, 'no', 0], [4, 4, 'yes', 20], [null, 2, 'unknown', 0]]);

test('rate: at or under 10, up to 5% over 5, more 0', function (int|float|null $most, string $fit, int $score) {
    $result = fit(['rate_max' => $most]);
    expect($result->criteria['rate'])->toBe($fit)->and($result->score)->toBe($score);
})->with([[4000, 'yes', 10], [5000, 'yes', 10], [3999, 'partly', 5], [3809.53, 'partly', 5], [3809.51, 'no', 0], [null, 'unknown', 0]]);

test('area: sizes that overlap 10, within 10% 5, further 0', function (?int $min, ?int $max, string $fit, int $score) {
    $result = fit(['area_min_sqft' => $min, 'area_max_sqft' => $max]);
    expect($result->criteria['area'])->toBe($fit)->and($result->score)->toBe($score);
})->with([
    'touches the largest' => [1100, 1400, 'yes', 10],
    'touches the smallest' => [800, 1000, 'yes', 10],
    'wants just more' => [1101, null, 'partly', 5],
    'wants 10% more' => [1222, null, 'partly', 5],
    'wants over 10% more' => [1223, null, 'no', 0],
    'wants just less' => [null, 999, 'partly', 5],
    'wants 10% less' => [null, 910, 'partly', 5],
    'wants much less' => [null, 909, 'no', 0],
    'nothing given' => [null, null, 'unknown', 0],
]);

test('possession: ready in time 5, up to 6 months late 3, later 0', function (?int $months, ?string $ready, string $fit, int $score) {
    $result = fit([], months: $months, possession: $ready);
    expect($result->criteria['possession'])->toBe($fit)->and($result->score)->toBe($score);
})->with([
    'on the day' => [6, '2027-07-01', 'yes', 5],
    'a day late' => [6, '2027-07-02', 'partly', 3],
    'six months late' => [6, '2028-01-01', 'partly', 3],
    'later than that' => [6, '2028-01-02', 'no', 0],
    'project has no date' => [6, null, 'unknown', 0],
    'customer gave none' => [null, '2027-07-01', 'unknown', 0],
]);

test('weights and tolerances come from the rules', function () {
    $rules = new MatchRules(['location' => 60, 'budget' => 40, 'bhk' => 0, 'rate' => 0, 'area' => 0, 'possession' => 0], partialPercent: 25, budgetPercent: 20);
    expect(fit(['budget_max' => 3_400_000, 'bhk' => 2], [3], rules: $rules)->score)->toBe(25);
});
