<?php

namespace App\Integrations\Http;

use App\Actions\Integrations\ReceiveInboundEvent;
use App\Actions\WhatsApp\UpdateMessageStatus;
use App\Enums\IntegrationKind;
use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/** Meta's webhooks for Lead Ads and WhatsApp. They only store what came; the queue does the work, so the answer is quick. */
class MetaWebhookController
{
    /** Meta checks the address once, when it is entered in the app. */
    public function verify(Request $request, string $source): Response
    {
        $token = Integration::of(self::kind($source))->credential('verify_token');
        $isOurs = $request->query('hub_mode') === 'subscribe' && $token !== '' && hash_equals($token, (string) $request->query('hub_verify_token'));

        return $isOurs ? response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']) : response('Wrong verify token', 403);
    }

    public function receive(Request $request, string $source, ReceiveInboundEvent $receive, UpdateMessageStatus $updateStatus): Response
    {
        $integration = Integration::enabled(self::kind($source));

        // Meta keeps trying for a while, so leads sent during a short switch-off still arrive.
        if (! $integration) {
            return response('Switched off', 503);
        }

        if (! Signature::matches($request->getContent(), $request->header('X-Hub-Signature-256'), $integration->credential('app_secret'))) {
            Log::warning("Webhook refused: signature does not match the app secret [{$source}]");

            return response('Wrong signature', 403);
        }

        foreach ((array) $request->json('entry') as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = (array) ($change['value'] ?? []);

                $integration->kind === IntegrationKind::Meta
                    ? $this->leadAd($integration, (string) ($change['field'] ?? ''), $value, $receive)
                    : $this->whatsApp($integration, $value, $receive, $updateStatus);
            }
        }

        return response('OK');
    }

    /** @param  array<string, mixed>  $value */
    private function leadAd(Integration $integration, string $field, array $value, ReceiveInboundEvent $receive): void
    {
        if ($field === 'leadgen' && isset($value['leadgen_id'])) {
            $receive->handle($integration, (string) $value['leadgen_id'], $value, self::time($value['created_time'] ?? null));
        }
    }

    /** @param  array<string, mixed>  $value */
    private function whatsApp(Integration $integration, array $value, ReceiveInboundEvent $receive, UpdateMessageStatus $updateStatus): void
    {
        // One business account can have several numbers; only ours is read.
        if ((string) data_get($value, 'metadata.phone_number_id') !== $integration->setting('phone_number_id')) {
            return;
        }

        $names = collect((array) ($value['contacts'] ?? []))->mapWithKeys(fn (array $contact) => [(string) ($contact['wa_id'] ?? '') => (string) data_get($contact, 'profile.name')]);

        foreach ((array) ($value['messages'] ?? []) as $message) {
            if (isset($message['id'], $message['from'])) {
                $name = $names->get((string) $message['from']);
                $receive->handle($integration, (string) $message['id'], ['message' => $message, 'name' => $name], self::time($message['timestamp'] ?? null), $name);
            }
        }

        foreach ((array) ($value['statuses'] ?? []) as $status) {
            $updateStatus->handle((string) ($status['id'] ?? ''), (string) ($status['status'] ?? ''), data_get($status, 'errors.0.title'));
        }
    }

    private static function time(mixed $timestamp): ?CarbonImmutable
    {
        return is_numeric($timestamp) ? CarbonImmutable::createFromTimestamp((int) $timestamp, config('app.timezone')) : null;
    }

    private static function kind(string $source): IntegrationKind
    {
        return $source === 'whatsapp' ? IntegrationKind::WhatsApp : IntegrationKind::Meta;
    }
}
