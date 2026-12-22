<?php

namespace App\Integrations\Adapters;

use App\Domain\Intake\RequirementText;
use App\Domain\Support\PhoneNumber;
use App\Integrations\Contracts\InboundAdapter;
use App\Integrations\Exceptions\NotAnEnquiry;
use App\Integrations\LeadData;
use App\Models\InboundEvent;
use App\Models\User;

/** A message someone sent to our WhatsApp number. */
class WhatsAppCloud implements InboundAdapter
{
    private const KINDS = ['image' => 'a photo', 'video' => 'a video', 'audio' => 'a voice message', 'document' => 'a document', 'location' => 'a location', 'contacts' => 'a contact', 'sticker' => 'a sticker'];

    public function parse(InboundEvent $event): LeadData
    {
        $payload = (array) $event->payload;
        $message = (array) ($payload['message'] ?? []);
        $phone = '+'.ltrim((string) ($message['from'] ?? ''), '+');

        if (in_array($message['type'] ?? '', ['reaction', 'system', 'unsupported', 'request_welcome'], true)) {
            throw new NotAnEnquiry('Not a message with text');
        }

        // An executive answering one of our alerts is not a customer.
        if (User::query()->where('is_active', true)->where(fn ($query) => $query->where('whatsapp_phone', $phone)->orWhere('phone', $phone))->exists()) {
            throw new NotAnEnquiry('From one of our own people');
        }

        $text = self::text($message);
        $advert = trim((string) data_get($message, 'referral.headline'));

        return new LeadData(
            sourceKey: 'whatsapp',
            name: trim((string) ($payload['name'] ?? '')) ?: 'WhatsApp '.PhoneNumber::display($phone),
            phone: $phone,
            projectHint: trim("{$advert} {$text}"),
            formName: $advert !== '' ? $advert : 'WhatsApp chat',
            message: $text,
            bhk: RequirementText::bhk($text),
            agreedToWhatsApp: true,
            isChat: true,
        );
    }

    /** @param  array<string, mixed>  $message */
    public static function text(array $message): string
    {
        $type = (string) ($message['type'] ?? '');

        $text = match ($type) {
            'text' => data_get($message, 'text.body'),
            'button' => data_get($message, 'button.text'),
            'interactive' => data_get($message, 'interactive.button_reply.title') ?? data_get($message, 'interactive.list_reply.title'),
            default => trim('Sent '.(self::KINDS[$type] ?? 'a message').'. Open WhatsApp to see it. '.data_get($message, "{$type}.caption", '')),
        };

        return mb_substr(trim((string) $text), 0, 2000);
    }
}
