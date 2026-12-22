<?php

namespace App\Enums;

use App\Models\UnitConfiguration;

/** What a customer's needs are compared on. */
enum MatchCriterion: string
{
    case Location = 'location';
    case Budget = 'budget';
    case Bhk = 'bhk';
    case Rate = 'rate';
    case Area = 'area';
    case Possession = 'possession';

    public function label(): string
    {
        return match ($this) {
            self::Bhk => 'Bedrooms',
            default => ucfirst($this->value),
        };
    }

    /** What the unit type offers, to read next to the mark. Needs project.locality and the property type. */
    public function offered(UnitConfiguration $offer): string
    {
        return match ($this) {
            self::Location => $offer->project->locality->name ?? $this->label(),
            self::Budget => $offer->priceLabel(),
            self::Bhk => $offer->name(),
            self::Rate => '₹'.number_format((float) $offer->rate_per_saleable_sqft).' per sq ft',
            self::Area => $offer->sizeLabel(),
            self::Possession => $offer->project->possession_on ? 'Ready '.$offer->project->possession_on->format('M Y') : $this->label(),
        };
    }
}
