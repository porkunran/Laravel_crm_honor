<?php

namespace App\Integrations;

use App\Enums\IntegrationKind;
use App\Integrations\Adapters\MetaLeadAds;
use App\Integrations\Adapters\PortalEmail;
use App\Integrations\Adapters\WebsiteForm;
use App\Integrations\Adapters\WhatsAppCloud;
use App\Integrations\Contracts\InboundAdapter;
use Illuminate\Contracts\Container\Container;

final class AdapterRegistry
{
    public function __construct(private readonly Container $container) {}

    public function for(IntegrationKind $kind): InboundAdapter
    {
        return $this->container->make(match ($kind) {
            IntegrationKind::Website => WebsiteForm::class,
            IntegrationKind::PortalEmail => PortalEmail::class,
            IntegrationKind::Meta => MetaLeadAds::class,
            IntegrationKind::WhatsApp => WhatsAppCloud::class,
        });
    }
}
