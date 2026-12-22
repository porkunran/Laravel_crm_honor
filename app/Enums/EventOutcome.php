<?php

namespace App\Enums;

enum EventOutcome: string
{
    case NewLead = 'new_lead';
    case ReturningCustomer = 'returning_customer';
    case AddedToLead = 'added_to_lead';
    case Message = 'message';
    case Test = 'test';

    public function label(): string
    {
        return match ($this) {
            self::NewLead => 'New lead',
            self::ReturningCustomer => 'Existing customer, new lead',
            self::AddedToLead => 'Existing customer, enquiry added',
            self::Message => 'Message added to their lead',
            self::Test => 'Test received',
        };
    }

    public function colour(): BadgeColour
    {
        return match ($this) {
            self::NewLead => BadgeColour::Success,
            self::ReturningCustomer, self::AddedToLead => BadgeColour::Warning,
            self::Message => BadgeColour::Info,
            self::Test => BadgeColour::Neutral,
        };
    }
}
