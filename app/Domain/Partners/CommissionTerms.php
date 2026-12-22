<?php

namespace App\Domain\Partners;

use App\Enums\CommissionType;
use App\Models\ChannelPartner;
use App\Models\Project;

/** What a broker earns on a project: their own agreed rate, otherwise the project's. */
final readonly class CommissionTerms
{
    private function __construct(public ?CommissionType $type, public float $value) {}

    public static function for(ChannelPartner $partner, Project $project): self
    {
        $own = $partner->rates()->where('project_id', $project->id)->first();

        return $own
            ? new self($own->commission_type, (float) $own->commission_value)
            : new self($project->commission_type, (float) $project->commission_value);
    }

    public function amount(int $agreementValue): int
    {
        return $this->type?->amountFor($agreementValue, $this->value) ?? 0;
    }
}
