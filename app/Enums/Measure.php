<?php

namespace App\Enums;

/** Every number the reports count. The value is its column in daily_metrics; MeasuredRecords says exactly what it counts. */
enum Measure: string
{
    case Leads = 'leads';
    case ValidLeads = 'valid_leads';
    case InTime = 'in_time';
    case Late = 'late';
    case Contacted = 'contacted';
    case VisitsPlanned = 'visits_planned';
    case VisitsDone = 'visits_done';
    case VisitsMissed = 'visits_missed';
    case Bookings = 'bookings';
    case BookingValue = 'booking_value';
    case Cancellations = 'cancellations';
    case Won = 'won';
    case Lost = 'lost';
    case Disqualified = 'disqualified';
    case FollowUpsDue = 'follow_ups_due';
    case FollowUpsDone = 'follow_ups_done';
    case FollowUpsMissed = 'follow_ups_missed';

    public function label(): string
    {
        return match ($this) {
            self::Leads => 'New leads',
            self::ValidLeads => 'Leads that were not disqualified',
            self::InTime => 'Contacted in time',
            self::Late => 'Not contacted in time',
            self::Contacted => 'First contacts',
            self::VisitsPlanned => 'Site visits planned',
            self::VisitsDone => 'Site visits done',
            self::VisitsMissed => 'Customer did not come',
            self::Bookings => 'Bookings',
            self::BookingValue => 'Booking value',
            self::Cancellations => 'Cancelled bookings',
            self::Won => 'Won leads',
            self::Lost => 'Lost leads',
            self::Disqualified => 'Disqualified leads',
            self::FollowUpsDue => 'Follow-ups due',
            self::FollowUpsDone => 'Follow-ups done',
            self::FollowUpsMissed => 'Follow-ups still open after their time',
        };
    }

    /** What the date of a record means in its list. */
    public function dateLabel(): string
    {
        return match ($this) {
            self::Leads, self::ValidLeads, self::InTime, self::Late => 'Enquired',
            self::Contacted => 'First contact',
            self::VisitsPlanned => 'Planned on',
            self::VisitsDone, self::VisitsMissed => 'Visit',
            self::Bookings, self::BookingValue => 'Booked',
            self::Cancellations => 'Cancelled',
            self::Won, self::Lost, self::Disqualified => 'Closed',
            self::FollowUpsDue, self::FollowUpsDone, self::FollowUpsMissed => 'Due',
        };
    }
}
