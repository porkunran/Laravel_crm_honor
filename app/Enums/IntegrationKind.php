<?php

namespace App\Enums;

/** The lead sources that arrive by themselves. Manual entry and Excel need no connection. */
enum IntegrationKind: string
{
    case Website = 'website';
    case PortalEmail = 'portal_email';
    case Meta = 'meta';
    case WhatsApp = 'whatsapp';

    public function label(): string
    {
        return match ($this) {
            self::Website => 'Website forms',
            self::PortalEmail => 'Portal email inbox',
            self::Meta => 'Facebook and Instagram Lead Ads',
            self::WhatsApp => 'WhatsApp Business',
        };
    }

    public function how(): string
    {
        return match ($this) {
            self::Website => 'Signed form posts from your site',
            self::PortalEmail => '99acres, Magicbricks and Housing.com alerts',
            self::Meta => 'Meta webhook, instant',
            self::WhatsApp => 'Cloud API: new chats become leads',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Website => 'home',
            self::PortalEmail => 'mail',
            self::Meta => 'flag',
            self::WhatsApp => 'whatsapp',
        };
    }
}
