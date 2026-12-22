<?php

namespace App\Http\Controllers;

use App\Domain\Reports\RecordRequest;
use App\Domain\Support\PhoneNumber;
use App\Enums\PermissionName;
use App\Models\User;
use App\Queries\LeadFacts;
use App\Queries\RecordList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The list behind a report number as CSV. Managers and admins only, and every export is logged. */
class ReportExportController
{
    public function __invoke(Request $request, RecordList $records, LeadFacts $facts): StreamedResponse
    {
        Gate::authorize(PermissionName::ViewTeam->value);

        /** @var User $actor */
        $actor = $request->user();
        $asked = RecordRequest::read($request->query(), $actor);
        $query = $records->get($asked->measure, $asked->scope, $asked->period, $asked->facts);
        $about = implode(', ', [$asked->period->label(), ...$asked->describe($facts)]);

        activity('reports')->causedBy($actor)->event('exported')->withProperties(['attributes' => ['list' => $asked->measure->label(), 'for' => $about, 'rows' => $query->clone()->count()]])->log("Exported {$asked->measure->label()}: {$about}");

        $rows = $query->lazy(200)->map(function ($record) use ($records, $asked, $actor) {
            $row = $records->row($record, $asked->measure, $actor);

            return [(string) $row['at']?->format('d/m/Y'), $row['lead']->code, $row['customer'], PhoneNumber::display($row['phone']), $row['project'], $row['source'], $row['person'], $row['detail']];
        });

        return CsvFile::download(str_replace('_', '-', $asked->measure->value)."-{$asked->period->from->toDateString()}-{$asked->period->to->toDateString()}.csv", [$asked->measure->dateLabel(), 'Lead', 'Customer', 'Mobile', 'Project', 'Source', 'Executive', 'Details'], $rows);
    }
}
