<?php

namespace App\Integrations\Parsers;

use App\Domain\Intake\RequirementText;
use App\Integrations\Exceptions\NeedsReview;
use App\Integrations\LeadData;
use App\Integrations\Mail\MailText;

/** A portal's lead alert. Each portal says which words it uses; the reading is the same. */
abstract class PortalMailParser
{
    /** The lead source's system_key. */
    abstract public function sourceKey(): string;

    abstract public function portal(): string;

    /** @return array{name: list<string>, phone: list<string>, email: list<string>, listing: list<string>, budget: list<string>, message: list<string>} */
    abstract protected function labels(): array;

    /** The listing as the subject line names it, for emails that don't repeat it in the text. */
    abstract protected function listingInSubject(string $subject): ?string;

    /** @param  array{from: string, subject: string, text: string, html: string}  $mail */
    public function parse(array $mail): LeadData
    {
        $labels = $this->labels();
        $text = new MailText($mail['text'], $mail['html'], array_merge(...array_values($labels)));

        $phone = $text->value(...$labels['phone']);
        $name = $text->value(...$labels['name']);

        if ($phone === null && $name === null) {
            throw new NeedsReview("Name and mobile number not found. {$this->portal()} may have changed its email layout");
        }

        $listing = $text->value(...$labels['listing']) ?? $this->listingInSubject($mail['subject']);
        $budget = RequirementText::budget($text->value(...$labels['budget']));

        return new LeadData(
            sourceKey: $this->sourceKey(),
            name: $name,
            phone: $phone,
            email: $text->value(...$labels['email']),
            projectHint: $listing,
            formName: $listing ? "{$listing} listing" : null,
            message: $text->value(...$labels['message']),
            bhk: RequirementText::bhk($listing),
            budgetMin: $budget['min'],
            budgetMax: $budget['max'],
        );
    }
}
