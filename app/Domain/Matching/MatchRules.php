<?php

namespace App\Domain\Matching;

use App\Domain\Support\Settings;
use App\Enums\MatchCriterion;

/** The points and tolerances from Settings. */
final readonly class MatchRules
{
    /** @param  array<string, int>  $weights  points per criterion, out of 100 together */
    public function __construct(
        public array $weights = ['location' => 30, 'budget' => 25, 'bhk' => 20, 'rate' => 10, 'area' => 10, 'possession' => 5],
        public int $threshold = 60,
        public int $partialPercent = 50,
        public int $budgetPercent = 10,
        public int $ratePercent = 5,
        public int $areaPercent = 10,
        public int $possessionMonths = 6,
    ) {}

    public static function from(Settings $settings): self
    {
        $weights = [];

        foreach (MatchCriterion::cases() as $criterion) {
            $weights[$criterion->value] = $settings->integer("matching.weight_{$criterion->value}");
        }

        return new self($weights, $settings->integer('matching.threshold'), $settings->integer('matching.partial_percent'), $settings->integer('matching.budget_percent'),
            $settings->integer('matching.rate_percent'), $settings->integer('matching.area_percent'), $settings->integer('matching.possession_months'));
    }

    public function weight(MatchCriterion $criterion): int
    {
        return $this->weights[$criterion->value];
    }
}
