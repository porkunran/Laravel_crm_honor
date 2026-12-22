<?php

namespace App\Integrations\Clients;

use App\Integrations\Exceptions\MetaError;
use App\Models\Integration;
use App\Models\WhatsAppTemplate;

/** WhatsApp Cloud API: sending and reading templates. */
class WhatsAppApi
{
    public function __construct(private readonly GraphApi $graph) {}

    /** @return string WhatsApp's id for the message, which later status updates refer to */
    public function sendText(Integration $integration, string $to, string $text): string
    {
        return $this->send($integration, $to, ['type' => 'text', 'text' => ['body' => $text, 'preview_url' => true]]);
    }

    /** @param  list<string>  $values  what fills {{1}}, {{2}}… */
    public function sendTemplate(Integration $integration, string $to, WhatsAppTemplate $template, array $values): string
    {
        // Meta refuses line breaks, tabs and long runs of spaces inside a blank.
        $parameters = array_map(fn (string $value) => ['type' => 'text', 'text' => trim((string) preg_replace('/\s+/u', ' ', $value)) ?: '-'], $values);

        return $this->send($integration, $to, ['type' => 'template', 'template' => [
            'name' => $template->name,
            'language' => ['code' => $template->language],
            'components' => $parameters ? [['type' => 'body', 'parameters' => $parameters]] : [],
        ]]);
    }

    /** @return list<array<string, mixed>> */
    public function templates(Integration $integration): array
    {
        return array_values((array) ($this->graph->get($integration, $integration->setting('business_account_id').'/message_templates', ['fields' => 'name,language,status,components', 'limit' => 200])['data'] ?? []));
    }

    /** @return array<string, mixed> */
    public function number(Integration $integration): array
    {
        return $this->graph->get($integration, $integration->setting('phone_number_id'), ['fields' => 'display_phone_number,verified_name']);
    }

    /** @param  array<string, mixed>  $message */
    private function send(Integration $integration, string $to, array $message): string
    {
        $answer = $this->graph->post($integration, $integration->setting('phone_number_id').'/messages', ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => ltrim($to, '+')] + $message);

        return (string) (data_get($answer, 'messages.0.id') ?: throw new MetaError('WhatsApp did not confirm the message'));
    }
}
