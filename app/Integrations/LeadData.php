<?php

namespace App\Integrations;

/** What every source boils down to. An adapter fills in what it was given; the pipeline does the rest. */
final readonly class LeadData
{
    public function __construct(
        public string $sourceKey,
        public ?string $name = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?int $projectId = null,
        public ?string $projectHint = null,
        public ?string $formName = null,
        /** The advert campaign as the source names it. */
        public ?string $campaign = null,
        public ?string $message = null,
        public ?int $bhk = null,
        public ?int $budgetMin = null,
        public ?int $budgetMax = null,
        public ?string $locationHint = null,
        /** They ticked a box or wrote to us, so WhatsApp messages are allowed. */
        public bool $agreedToWhatsApp = false,
        /** One line of a chat: it joins the lead they already have instead of counting as another enquiry. */
        public bool $isChat = false,
    ) {}
}
