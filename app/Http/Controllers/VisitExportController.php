<?php

namespace App\Http\Controllers;

use App\Domain\Support\PhoneNumber;
use App\Models\SiteVisit;
use App\Models\User;
use App\Queries\VisitListQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One month of site visits as CSV. Managers and admins only, and every export is logged. */
class VisitExportController
{
    public function __invoke(Request $request, VisitListQuery $visits): StreamedResponse
    {
        Gate::authorize('export', SiteVisit::class);

        $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'project' => ['nullable', 'integer'], 'person' => ['nullable', 'integer']]);
        $month = CarbonImmutable::parse(($request->string('month')->value() ?: now()->format('Y-m')).'-01');

        /** @var User $actor */
        $actor = $request->user();
        $query = $visits->between($actor, $month, $month->endOfMonth(), $request->integer('project') ?: null, $request->integer('person') ?: null);

        activity('visits')->causedBy($actor)->event('exported')->withProperties(['attributes' => ['month' => $month->format('m/Y'), 'rows' => (clone $query)->count()]])->log("Exported site visits of {$month->format('m/Y')}");

        return response()->streamDownload(function () use ($query) {
            $file = fopen('php://output', 'w');

            if ($file === false) {
                return;
            }

            // The mark makes Excel read names in Tamil and other scripts correctly.
            fwrite($file, "\u{FEFF}");
            fputcsv($file, ['Date', 'Time', 'Customer', 'Mobile', 'Project', 'Executive', 'Visitors', 'Pickup', 'Status', 'Interest'], escape: '');

            foreach ($query->lazy(200) as $visit) {
                fputcsv($file, array_map(self::plain(...), [
                    $visit->scheduled_at->format('d/m/Y'), $visit->scheduled_at->format('H:i'), $visit->customer->name, PhoneNumber::display($visit->customer->primary_phone), $visit->projectName(),
                    $visit->assignee->name ?? '', (string) $visit->visitors, $visit->pickup->label(), $visit->status->label(), $visit->feedback?->interest->label() ?? '',
                ]), escape: '');
            }

            fclose($file);
        }, "site-visits-{$month->format('Y-m')}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A name starting with = or @ would run as a formula in Excel. */
    private static function plain(string $value): string
    {
        return preg_match('/^[=@\t\r+-](?!91 \d)/', $value) === 1 ? "'{$value}" : $value;
    }
}
