<?php

namespace App\Domain\Reports;

use App\Enums\LeadFact;
use App\Enums\Measure;
use App\Models\User;
use App\Queries\LeadFacts;
use Carbon\CarbonImmutable;

/** Reads the address made by RecordLink, for the list and its CSV. The viewer's own access always limits what it returns. */
final readonly class RecordRequest
{
    /** @param  array<value-of<LeadFact>, string>  $facts */
    private function __construct(public Measure $measure, public Period $period, public ReportScope $scope, public array $facts) {}

    /** @param  array<string, mixed>  $input */
    public static function read(array $input, User $viewer): self
    {
        $measure = Measure::tryFrom(self::text($input['measure'] ?? null)) ?? abort(404);
        $from = Period::date(self::text($input['from'] ?? null)) ?? CarbonImmutable::today()->startOfMonth();
        $to = Period::date(self::text($input['to'] ?? null)) ?? CarbonImmutable::today();
        $facts = [];

        foreach (is_array($input['facts'] ?? null) ? $input['facts'] : [] as $key => $value) {
            $fact = LeadFact::tryFrom((string) $key);

            // Objections are raised on visits, so only a list of visits can be narrowed by them.
            if ($fact === null || ! ctype_digit(self::text($value)) || ($fact === LeadFact::Objection && $measure !== Measure::VisitsDone)) {
                abort(404);
            }

            $facts[$fact->value] = self::text($value);
        }

        $id = fn (string $key) => ctype_digit($text = self::text($input[$key] ?? null)) ? (int) $text : null;

        return new self($measure, Period::custom($from, $to), ReportScope::for($viewer, $id('project'), $id('source'), $id('person')), $facts);
    }

    /** @return list<string> everything the list is narrowed by, in words */
    public function describe(LeadFacts $facts): array
    {
        $names = [
            $this->scope->projectId === null ? null : $facts->labels(LeadFact::Project)[$this->scope->projectId] ?? null,
            $this->scope->sourceId === null ? null : $facts->labels(LeadFact::Source)[$this->scope->sourceId] ?? null,
            $this->scope->personId === null ? null : $facts->labels(LeadFact::Person)[$this->scope->personId] ?? null,
        ];

        foreach ($this->facts as $key => $value) {
            $label = $facts->labels(LeadFact::from($key))[(int) $value] ?? 'Unknown';
            $names[] = match (LeadFact::from($key)) {
                LeadFact::Reached => "reached: {$label}",
                LeadFact::Stage => "from stage: {$label}",
                default => $label,
            };
        }

        return array_values(array_filter($names));
    }

    /** @return array<string, mixed> */
    public function query(): array
    {
        return array_filter(['measure' => $this->measure->value, 'from' => $this->period->from->toDateString(), 'to' => $this->period->to->toDateString(), 'project' => $this->scope->projectId, 'source' => $this->scope->sourceId, 'person' => $this->scope->personId, 'facts' => $this->facts], fn (mixed $value) => $value !== null && $value !== []);
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
