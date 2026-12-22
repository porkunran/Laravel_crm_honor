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
    case PartnerClaim = 'partner_claim';
    case VisitReminder = 'visit_reminder';
    case BlockEnded = 'block_ended';
    case Booking = 'booking';
    case BookingCancelled = 'booking_cancelled';
    case PaymentDue = 'payment_due';
    case PaymentOverdue = 'payment_overdue';
    case LoanPending = 'loan_pending';

    public function category(): string
    {
        return match ($this) {
            self::NewLead, self::ReEnquiry, self::Reassigned, self::Unassigned, self::NotContacted, self::PartnerClaim => 'leads',
            self::DueSoon, self::Overdue, self::MovedOften, self::ManagerReview => 'follow_ups',
            self::VisitReminder => 'visits',
            self::BlockEnded, self::Booking, self::BookingCancelled, self::PaymentDue, self::PaymentOverdue, self::LoanPending => 'bookings',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::NewLead, self::ReEnquiry => 'inbox',
            self::Reassigned, self::Unassigned => 'users',
            self::NotContacted, self::Overdue, self::PaymentOverdue => 'alert',
            self::DueSoon, self::MovedOften, self::PaymentDue, self::LoanPending => 'clock',
            self::ManagerReview, self::PartnerClaim => 'triangle',
            self::VisitReminder => 'map-pin',
            self::BlockEnded => 'lock',
            self::BookingCancelled => 'x',
            self::Booking => 'check',
        };
    }

    public function colour(): BadgeColour
    {
        return match ($this) {
            self::NewLead, self::ReEnquiry => BadgeColour::Brand,
            self::NotContacted, self::Overdue, self::PaymentOverdue, self::BookingCancelled => BadgeColour::Danger,
            self::MovedOften, self::ManagerReview, self::Unassigned, self::PartnerClaim, self::VisitReminder, self::PaymentDue, self::LoanPending => BadgeColour::Warning,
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
