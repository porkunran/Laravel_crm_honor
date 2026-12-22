<?php

namespace App\Integrations\Adapters;

use App\Integrations\Contracts\InboundAdapter;
use App\Integrations\Exceptions\NotAnEnquiry;
use App\Integrations\LeadData;
use App\Integrations\Parsers\HousingMail;
use App\Integrations\Parsers\MagicbricksMail;
use App\Integrations\Parsers\Portal99acresMail;
use App\Integrations\Parsers\PortalMailParser;
use App\Models\InboundEvent;
use App\Models\Integration;
use Illuminate\Support\Str;

/** Lead alerts from the property portals. Who sent the email decides which parser reads it. */
class PortalEmail implements InboundAdapter
{
    /** @var array<string, class-string<PortalMailParser>> by lead source */
    public const PARSERS = ['99acres' => Portal99acresMail::class, 'magicbricks' => MagicbricksMail::class, 'housing' => HousingMail::class];

    private const SENDERS = [
        ['pattern' => '*@99acres.com', 'portal' => '99acres'], ['pattern' => '*.99acres.com', 'portal' => '99acres'],
        ['pattern' => '*@magicbricks.com', 'portal' => 'magicbricks'], ['pattern' => '*.magicbricks.com', 'portal' => 'magicbricks'],
        ['pattern' => '*@housing.com', 'portal' => 'housing'], ['pattern' => '*.housing.com', 'portal' => 'housing'],
    ];

    public function parse(InboundEvent $event): LeadData
    {
        /** @var array{from: string, subject: string, text: string, html: string} $mail */
        $mail = (array) $event->payload + ['from' => '', 'subject' => '', 'text' => '', 'html' => ''];
        $parser = self::parserFor($event->integration, $mail['from']) ?? throw new NotAnEnquiry('Not from a portal we read');

        $event->source_key = $parser->sourceKey();

        return $parser->parse($mail);
    }

    public static function parserFor(Integration $integration, string $from): ?PortalMailParser
    {
        foreach ([...self::extraSenders($integration), ...self::SENDERS] as $rule) {
            if (Str::is($rule['pattern'], $from) && isset(self::PARSERS[$rule['portal']])) {
                return new (self::PARSERS[$rule['portal']]);
            }
        }

        return null;
    }

    /** @return list<array{pattern: string, portal: string}> rules an admin added */
    public static function extraSenders(Integration $integration): array
    {
        return array_values((array) ($integration->settings['senders'] ?? []));
    }
}
