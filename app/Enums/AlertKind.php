<?php

namespace App\Enums;

/** Every alert the notification centre can hold. */
enum AlertKind: string
{
    case NewLead = 'new_lead';
    case ReEnquiry = 're_enquiry';
    case Reassigned = 'reassigned';
    case Unassigned = 'unassigned';
    case NotContacted = 'not_contacted';
    case DueSoon = 'due_soon';
    case Overdue = 'overdue';
    case MovedOften = 'moved_often';
    case ManagerReview = 'manager_review';
    case Booking = 'booking';

    public function category(): string
    {
        return match ($this) {
            self::NewLead, self::ReEnquiry, self::Reassigned, self::Unassigned, self::NotContacted => 'leads',
            self::DueSoon, self::Overdue, self::MovedOften, self::ManagerReview => 'follow_ups',
            self::Booking => 'bookings',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::NewLead, self::ReEnquiry => 'inbox',
            self::Reassigned, self::Unassigned => 'users',
            self::NotContacted, self::Overdue => 'alert',
            self::DueSoon, self::MovedOften => 'clock',
            self::ManagerReview => 'triangle',
            self::Booking => 'check',
        };
    }

    public function colour(): BadgeColour
    {
        return match ($this) {
            self::NewLead, self::ReEnquiry => BadgeColour::Brand,
            self::NotContacted, self::Overdue => BadgeColour::Danger,
            self::MovedOften, self::ManagerReview, self::Unassigned => BadgeColour::Warning,
            self::Booking => BadgeColour::Success,
            default => BadgeColour::Neutral,
        };
    }

    /** A reminder a few minutes ahead is only useful on screen. */
    public function sendsEmail(): bool
    {
        return $this !== self::DueSoon;
    }
}
