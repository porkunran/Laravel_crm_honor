<?php

namespace App\Integrations\Http;

use App\Actions\Integrations\ReceiveInboundEvent;
use App\Enums\IntegrationKind;
use App\Models\Integration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /api/leads: a form on our website, sent from its server and signed with the shared secret. */
class WebsiteLeadController
{
    /** An older request is a copy someone kept, or a server clock that is wrong. */
    private const SECONDS_VALID = 300;

    public function __invoke(Request $request, ReceiveInboundEvent $receive): JsonResponse
    {
        $integration = Integration::enabled(IntegrationKind::Website);

        if (! $integration) {
            return response()->json(['message' => 'Website forms are switched off in the CRM.'], 503);
        }

        $body = $request->getContent();
        $time = (string) $request->header('X-Timestamp');

        if (! ctype_digit($time) || abs(now()->getTimestamp() - (int) $time) > self::SECONDS_VALID || ! Signature::matches("{$time}.{$body}", $request->header('X-Signature'), $integration->credential('secret'))) {
            return response()->json(['message' => 'The signature or timestamp is wrong.'], 401);
        }

        $form = json_decode($body, true);

        if (! is_array($form) || $form === [] || array_is_list($form)) {
            return response()->json(['message' => 'Send the form as a JSON object.'], 422);
        }

        // Kept even with a wrong number or no name: an admin can still save the enquiry from the review queue.
        $id = is_scalar($form['id'] ?? null) && $form['id'] !== '' ? mb_substr((string) $form['id'], 0, 190) : 'sha256:'.hash('sha256', "{$time}.{$body}");
        $event = $receive->handle($integration, $id, $form, title: is_string($form['name'] ?? null) ? $form['name'] : null);

        return response()->json(['message' => 'Received', 'reference' => $event->id], 202);
    }
}
