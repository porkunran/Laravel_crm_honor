<?php

namespace App\Enums;

/** Fixed meanings behind the lead stages. Admins may rename or add stages; code relies on these. */
enum SystemStage: string
{
    case New = 'open.new';
    case Contacted = 'open.contacted';
    case Qualified = 'open.qualified';
    case VisitScheduled = 'open.visit_scheduled';
    case VisitDone = 'open.visit_done';
    case Negotiation = 'open.negotiation';
    case Won = 'closed.won';
    case Lost = 'closed.lost';
    case Disqualified = 'closed.disqualified';

    public function isOpen(): bool
    {
        return str_starts_with($this->value, 'open.');
    }

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Contacted => 'Contacted',
            self::Qualified => 'Qualified',
            self::VisitScheduled => 'Visit scheduled',
            self::VisitDone => 'Visit done',
            self::Negotiation => 'Negotiation',
            self::Won => 'Won',
            self::Lost => 'Lost',
            self::Disqualified => 'Disqualified',
        };
    }

    public function phase(): StagePhase
    {
        return match ($this) {
            self::New, self::Contacted, self::Qualified => StagePhase::Telecalling,
            self::VisitScheduled, self::VisitDone, self::Negotiation => StagePhase::Sales,
            self::Won, self::Lost, self::Disqualified => StagePhase::Closed,
        };
    }
}
