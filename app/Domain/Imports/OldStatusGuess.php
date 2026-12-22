<?php

namespace App\Domain\Imports;

/** What a status of another CRM most likely means here. Only a suggestion: a person checks each one before anything is imported. */
final class OldStatusGuess
{
    /**
     * The first pattern that fits wins, so "not interested" comes before "interested".
     *
     * @var list<array{0: string, 1: string, 2: string|null, 3: string|null}> pattern, stage, call status, reason
     */
    private const RULES = [
        ['/not\s*interest|no\s*interest/', 'stage.lost', null, 'lost_reason.not_interested'],
        ['/do\s*not\s*(call|contact)|dnd|opted?\s*out/', 'stage.lost', null, 'lost_reason.opted_out'],
        ['/(bought|purchased|booked)\s*(else|other)|competitor/', 'stage.lost', null, 'lost_reason.bought_elsewhere'],
        ['/(booking|deal)\s*cancel|cancel\w*\s*booking/', 'stage.lost', null, 'lost_reason.booking_cancelled'],
        ['/budget|price\s*(high|issue)/', 'stage.lost', null, 'lost_reason.budget_mismatch'],
        ['/loan\s*(reject|not)/', 'stage.lost', null, 'lost_reason.loan_rejected'],
        ['/wrong\s*(no|num)|invalid/', 'stage.disqualified', null, 'disqualify_reason.invalid_contact'],
        ['/duplicate|repeated/', 'stage.disqualified', null, 'disqualify_reason.duplicate'],
        ['/junk|spam|fake|broker|disqualif|unqualif|not\s*qualif/', 'stage.disqualified', null, 'disqualify_reason.spam'],
        ['/\blost\b|dead|dropped|closed\s*lost/', 'stage.lost', null, null],
        ['/\bwon\b|booked|\bsold\b|convert|registered/', 'stage.won', null, null],
        ['/negotiat|token|closing/', 'stage.negotiation', null, null],
        ['/visit(ed)?\s*(done|complete|over)|\bvisited\b|revisit/', 'stage.visit_done', null, null],
        ['/visit/', 'stage.visit_scheduled', null, null],
        ['/call\s*(back|later)/', 'stage.contacted', 'call_status.callback', null],
        ['/future|later|postpone|hold/', 'stage.contacted', 'call_status.future_prospect', null],
        ['/not\s*respond|no\s*response|unresponsive/', 'stage.contacted', 'call_status.not_responding', null],
        ['/\brnr\b|ring|not?\s*(answer|pick|reach|attend|connect)|unreach|switch|busy|dnp/', 'stage.new', 'call_status.rnr', null],
        ['/interest|qualif|\bhot\b|\bwarm\b|prospect/', 'stage.qualified', null, null],
        ['/contact|connect|follow|progress|cold|spoke/', 'stage.contacted', null, null],
        ['/\bnew\b|fresh|open|unread|enquir|inquir/', 'stage.new', null, null],
    ];

    /** @return array{stage: string, call_status: string|null, reason: string|null}|null system keys */
    public static function for(string $name): ?array
    {
        $name = trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($name)));

        foreach (self::RULES as [$pattern, $stage, $callStatus, $reason]) {
            if (preg_match($pattern, $name) === 1) {
                return ['stage' => $stage, 'call_status' => $callStatus, 'reason' => $reason];
            }
        }

        return null;
    }

    /** "RNR 2" was the second missed call. */
    public static function missedCalls(string $name): int
    {
        return preg_match('/([1-9])\s*$/', trim($name), $parts) === 1 ? min((int) $parts[1], 9) : 1;
    }
}
