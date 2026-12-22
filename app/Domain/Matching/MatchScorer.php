<?php

namespace App\Domain\Matching;

use App\Enums\Fit;
use App\Enums\LocalityType;
use App\Enums\MatchCriterion;
use App\Models\CustomerRequirement;
use App\Models\Locality;
use App\Models\UnitConfiguration;
use Carbon\CarbonImmutable;

/**
 * Scores what a customer needs against a unit type, out of 100. Area and rate are on saleable area,
 * and the price leaves out GST and registration. Anything the customer has not told us earns nothing.
 * Needs the requirement's localities and timeline, and the unit type's project.locality.
 */
final readonly class MatchScorer
{
    public function __construct(private MatchRules $rules) {}

    public function score(CustomerRequirement $need, UnitConfiguration $offer): MatchResult
    {
        $fits = [
            MatchCriterion::Location->value => $this->location($need, $offer->project->locality),
            MatchCriterion::Budget->value => $this->budget($need, $offer),
            MatchCriterion::Bhk->value => $this->bedrooms($need, $offer),
            MatchCriterion::Rate->value => $this->rate($need, $offer),
            MatchCriterion::Area->value => $this->area($need, $offer),
            MatchCriterion::Possession->value => $this->possession($need, $offer->project->possession_on),
        ];

        $points = 0;

        foreach ($fits as $criterion => $fit) {
            $points += $this->rules->weights[$criterion] * match ($fit) {
                Fit::Yes => 100,
                Fit::Partly => $this->rules->partialPercent,
                default => 0,
            };
        }

        return new MatchResult(intdiv($points + 50, 100), array_map(fn (Fit $fit) => $fit->value, $fits));
    }

    /** Asking for a whole corridor, such as OMR, is met by any place on it. */
    private function location(CustomerRequirement $need, ?Locality $place): Fit
    {
        if ($need->localities->isEmpty() || $place === null) {
            return Fit::Unknown;
        }

        $corridor = self::corridorOf($place);

        return match (true) {
            $need->localities->contains(fn (Locality $wanted) => $wanted->id === $place->id || $wanted->id === $corridor) => Fit::Yes,
            $need->localities->contains(fn (Locality $wanted) => self::corridorOf($wanted) === $corridor) => Fit::Partly,
            default => Fit::No,
        };
    }

    /** The unit type has a price range; the price nearest to the budget counts. */
    private function budget(CustomerRequirement $need, UnitConfiguration $offer): Fit
    {
        if (! $need->budget_min && ! $need->budget_max) {
            return Fit::Unknown;
        }

        if ($need->budget_max && $offer->price_min > $need->budget_max) {
            return $offer->price_min * 100 <= $need->budget_max * (100 + $this->rules->budgetPercent) ? Fit::Partly : Fit::No;
        }

        // Cheaper than they planned is still a fit, less so when it is much cheaper.
        return $need->budget_min && $offer->price_max * 100 < $need->budget_min * (100 - $this->rules->budgetPercent) ? Fit::Partly : Fit::Yes;
    }

    /** 4 stands for four or more, on both sides. */
    private function bedrooms(CustomerRequirement $need, UnitConfiguration $offer): Fit
    {
        return $need->bhk === null ? Fit::Unknown : match (abs($need->bhk - $offer->bhk)) {
            0 => Fit::Yes,
            1 => Fit::Partly,
            default => Fit::No,
        };
    }

    private function rate(CustomerRequirement $need, UnitConfiguration $offer): Fit
    {
        $wanted = (float) $need->rate_max;
        $rate = (float) $offer->rate_per_saleable_sqft;

        return match (true) {
            $wanted <= 0 => Fit::Unknown,
            $rate <= $wanted => Fit::Yes,
            // Rounded to paise, so exactly 5% above is not lost to a floating point tail.
            $rate <= round($wanted * (100 + $this->rules->ratePercent) / 100, 2) => Fit::Partly,
            default => Fit::No,
        };
    }

    private function area(CustomerRequirement $need, UnitConfiguration $offer): Fit
    {
        [$from, $to] = [(int) $need->area_min_sqft, (int) $need->area_max_sqft];

        if (! $from && ! $to) {
            return Fit::Unknown;
        }

        $tolerance = $this->rules->areaPercent;

        return match (true) {
            (! $from || $offer->saleable_max_sqft >= $from) && (! $to || $offer->saleable_min_sqft <= $to) => Fit::Yes,
            (! $from || $offer->saleable_max_sqft * 100 >= $from * (100 - $tolerance)) && (! $to || $offer->saleable_min_sqft * 100 <= $to * (100 + $tolerance)) => Fit::Partly,
            default => Fit::No,
        };
    }

    /** The need date counts from when the customer last told us what they want. */
    private function possession(CustomerRequirement $need, ?CarbonImmutable $possession): Fit
    {
        $months = $need->timeline?->meta['months'] ?? null;

        if ($months === null || $possession === null) {
            return Fit::Unknown;
        }

        $needed = CarbonImmutable::parse($need->updated_at ?? now())->startOfDay()->addMonthsNoOverflow((int) $months);

        return match (true) {
            $possession->lte($needed) => Fit::Yes,
            $possession->lte($needed->addMonthsNoOverflow($this->rules->possessionMonths)) => Fit::Partly,
            default => Fit::No,
        };
    }

    private static function corridorOf(Locality $place): int
    {
        return $place->type === LocalityType::Corridor ? $place->id : ($place->parent_id ?? $place->id);
    }
}
