<?php

namespace App\Enums;

enum TimelineFilter: string
{
    case All = 'all';
    case Calls = 'calls';
    case Messages = 'messages';
    case FollowUps = 'follow_ups';
    case Stages = 'stages';
    case Notes = 'notes';

    public function label(): string
    {
        return match ($this) {
            self::All => 'All',
            self::Calls => 'Calls',
            self::Messages => 'Messages',
            self::FollowUps => 'Follow-ups',
            self::Stages => 'Stage changes',
            self::Notes => 'Notes',
        };
    }

    /** @return list<ActivityType> empty means every type */
    public function types(): array
    {
        return match ($this) {
            self::All => [],
            self::Calls => [ActivityType::Call],
            self::Messages => [ActivityType::WhatsApp, ActivityType::Email],
            self::FollowUps => [ActivityType::FollowUp],
            self::Stages => [ActivityType::Stage, ActivityType::Booking],
            self::Notes => [ActivityType::Note],
        };
    }
}
