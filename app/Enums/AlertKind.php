<?php

namespace App\Enums;

/** Every alert the notification centre can hold. */
enum AlertKind: string
{
    case NewLead = 'new_lead';
    case ReEnquiry = 're_enquiry';
    case Reassigned = 'reassigned';
    case CustomerMessage = 'customer_message';
    case MessageFailed = 'message_failed';
    case LeadsImported = 'leads_imported';
    case ImportDone = 'import_done';
    case EnquiryReview = 'enquiry_review';
    case IntegrationProblem = 'integration_problem';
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
    case Matches = 'matches';
    case MatchNoReply = 'match_no_reply';

    public function category(): string
    {
        return match ($this) {
            self::NewLead, self::ReEnquiry, self::Reassigned, self::Unassigned, self::NotContacted, self::PartnerClaim,
            self::CustomerMessage, self::MessageFailed, self::LeadsImported, self::ImportDone, self::EnquiryReview, self::IntegrationProblem => 'leads',
            self::DueSoon, self::Overdue, self::MovedOften, self::ManagerReview => 'follow_ups',
            self::VisitReminder => 'visits',
            self::BlockEnded, self::Booking, self::BookingCancelled, self::PaymentDue, self::PaymentOverdue, self::LoanPending => 'bookings',
            self::Matches, self::MatchNoReply => 'matches',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::NewLead, self::ReEnquiry, self::LeadsImported => 'inbox',
            self::CustomerMessage, self::MessageFailed => 'whatsapp',
            self::EnquiryReview, self::IntegrationProblem => 'triangle',
            self::Reassigned, self::Unassigned => 'users',
            self::NotContacted, self::Overdue, self::PaymentOverdue => 'alert',
            self::DueSoon, self::MovedOften, self::PaymentDue, self::LoanPending => 'clock',
            self::ManagerReview, self::PartnerClaim => 'triangle',
            self::VisitReminder => 'map-pin',
            self::BlockEnded => 'lock',
            self::BookingCancelled => 'x',
            self::Booking, self::ImportDone => 'check',
            self::Matches, self::MatchNoReply => 'star',
        };
    }

    public function colour(): BadgeColour
    {
        return match ($this) {
            self::NewLead, self::ReEnquiry, self::CustomerMessage, self::LeadsImported, self::Matches => BadgeColour::Brand,
            self::NotContacted, self::Overdue, self::PaymentOverdue, self::BookingCancelled, self::MessageFailed, self::IntegrationProblem => BadgeColour::Danger,
            self::MovedOften, self::ManagerReview, self::Unassigned, self::PartnerClaim, self::VisitReminder, self::PaymentDue, self::LoanPending, self::EnquiryReview => BadgeColour::Warning,
            self::Booking, self::ImportDone => BadgeColour::Success,
            default => BadgeColour::Neutral,
        };
    }

    /** A reminder a few minutes ahead, or each line of a chat, is only useful on screen. */
    public function sendsEmail(): bool
    {
        return $this !== self::DueSoon && $this !== self::CustomerMessage;
    }

    /** Urgent alerts also go to the executive's WhatsApp. */
    public function isUrgent(): bool
    {
        return $this === self::NewLead || $this === self::Overdue || $this === self::Matches;
    }
}
