<?php

namespace App\Domain\Intake;

use App\Domain\Support\PhoneNumber;
use App\Integrations\Adapters\WhatsAppCloud;
use App\Integrations\Mail\MailText;
use App\Models\InboundEvent;

/** What a stored event says, for a person to read, and the details that can be picked out of it. */
final readonly class EventPreview
{
    public function __construct(public string $text, public string $name, public string $mobile, public string $email) {}

    public static function of(InboundEvent $event): self
    {
        $payload = $event->payload;

        if ($payload === null) {
            return new self('', '', '', '');
        }

        $answers = match (true) {
            isset($payload['message']) && is_array($payload['message']) => ['name' => (string) ($payload['name'] ?? ''), 'mobile' => (string) ($payload['message']['from'] ?? ''), 'message' => WhatsAppCloud::text($payload['message'])],
            isset($payload['lead']) => collect((array) ($payload['lead']['field_data'] ?? []))->mapWithKeys(fn (array $field) => [(string) $field['name'] => implode(', ', array_map(strval(...), (array) ($field['values'] ?? [])))])->all(),
            array_key_exists('html', $payload) => [],
            default => array_filter($payload, is_scalar(...)),
        };

        $lines = [];

        foreach ($answers as $key => $answer) {
            $lines[] = str($key)->headline().': '.$answer;
        }

        $text = array_key_exists('html', $payload) ? trim("{$payload['subject']}\n\n".MailText::readable((string) $payload['text'], (string) $payload['html'])) : implode("\n", $lines);
        $pick = fn (string $pattern): string => (string) collect($answers)->first(fn (mixed $answer, string $key) => preg_match($pattern, $key) === 1, '');
        $mobile = $pick('/mobile|phone/i');

        if ($mobile === '' && preg_match('/(?:\+?91[\s-]?|\b0)?[6-9]\d{4}[\s-]?\d{5}\b/', $text, $found) === 1) {
            $mobile = $found[0];
        }

        return new self($text, trim($pick('/^(full_)?name$/i')), PhoneNumber::display(PhoneNumber::toE164($mobile)) ?: $mobile, trim($pick('/email/i')));
    }
}
