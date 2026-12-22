<?php

namespace App\Enums;

enum ActivityType: string
{
    case Enquiry = 'enquiry';
    case Call = 'call';
    case WhatsApp = 'whatsapp';
    case Email = 'email';
    case Note = 'note';
    case FollowUp = 'follow_up';
    case Stage = 'stage';
    case Assignment = 'assignment';
    case Visit = 'visit';
    case Booking = 'booking';
    case Details = 'details';

    public function icon(): string
    {
        return match ($this) {
            self::Enquiry => 'inbox',
            self::Call => 'phone',
            self::WhatsApp => 'whatsapp',
            self::Email => 'mail',
            self::Note => 'edit',
            self::FollowUp => 'clock',
            self::Stage => 'chevron-right',
            self::Assignment => 'users',
            self::Visit => 'map-pin',
            self::Booking => 'check',
            self::Details => 'info',
        };
    }

    /** The same colour for each kind of event on every screen. */
    public function colour(): BadgeColour
    {
        return match ($this) {
            self::Call => BadgeColour::Info,
            self::WhatsApp, self::Booking => BadgeColour::Success,
            self::Email, self::Enquiry => BadgeColour::Violet,
            self::FollowUp => BadgeColour::Brand,
            self::Visit => BadgeColour::Warning,
            default => BadgeColour::Neutral,
        };
    }
}
