<?php

namespace App\Actions\Integrations;

use App\Integrations\Clients\GraphApi;
use App\Integrations\Exceptions\MetaError;
use App\Models\LeadForm;
use Illuminate\Validation\ValidationException;

/** Asks Meta to send a test lead for a form. It comes back through the webhook like a real one, but makes no lead. */
class SendTestLead
{
    public function __construct(private readonly GraphApi $graph) {}

    public function handle(LeadForm $form): void
    {
        try {
            $this->graph->post($form->integration()->firstOrFail(), "{$form->external_id}/test_leads");
        } catch (MetaError $exception) {
            // Meta keeps one test lead per form.
            throw ValidationException::withMessages(['connection' => $exception->getMessage().'. If a test lead already exists, delete it in Meta\'s Lead Ads Testing Tool first.']);
        }
    }
}
