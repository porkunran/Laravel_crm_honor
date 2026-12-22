<?php

namespace App\Domain\Reports;

use App\Enums\LeadFact;
use App\Enums\Measure;

/** The address of the list behind a number. */
final class RecordLink
{
    /** @param  array<value-of<LeadFact>, int|string>  $facts */
    public static function to(Measure $measure, ReportScope $scope, Period $period, array $facts = [], ?int $project = null, ?int $source = null, ?int $person = null): string
    {
        return route('reports.records', array_filter([
            'measure' => $measure->value, 'from' => $period->from->toDateString(), 'to' => $period->to->toDateString(),
            'project' => $project ?? $scope->projectId, 'source' => $source ?? $scope->sourceId, 'person' => $person ?? $scope->personId,
        ], fn (mixed $value) => $value !== null) + ($facts ? ['facts' => $facts] : []));
    }
}
