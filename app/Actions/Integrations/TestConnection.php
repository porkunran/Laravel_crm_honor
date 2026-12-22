<?php

namespace App\Actions\Integrations;

use App\Actions\WhatsApp\SyncWhatsAppTemplates;
use App\Domain\Support\PhoneNumber;
use App\Enums\IntegrationKind;
use App\Integrations\Clients\GraphApi;
use App\Integrations\Clients\Turnstile;
use App\Integrations\Clients\WhatsAppApi;
use App\Integrations\Contracts\Mailbox;
use App\Integrations\Exceptions\MetaError;
use App\Integrations\Http\Signature;
use App\Models\Integration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Tries a connection for real and says what it found. Never makes a lead. */
class TestConnection
{
    public const MAILBOX_PROBLEM = "The mailbox can't be opened. Check the server, email address and password.";

    public function __construct(
        private readonly GraphApi $graph,
        private readonly WhatsAppApi $whatsApp,
        private readonly Mailbox $mailbox,
        private readonly RefreshLeadForms $refreshForms,
        private readonly SyncWhatsAppTemplates $syncTemplates,
        private readonly RecordIntegrationProblem $problems,
        private readonly Turnstile $turnstile,
    ) {}

    /** @return string what works, for a snackbar */
    public function handle(Integration $integration): string
    {
        try {
            $result = match ($integration->kind) {
                IntegrationKind::Website => $this->website($integration),
                IntegrationKind::PortalEmail => $this->mailbox($integration),
                IntegrationKind::Meta => $this->meta($integration),
                IntegrationKind::WhatsApp => $this->whatsApp($integration),
            };
        } catch (MetaError $exception) {
            $this->problems->handle($integration, $exception->getMessage());

            throw ValidationException::withMessages(['connection' => $exception->getMessage()]);
        }

        $this->problems->clear($integration);

        return $result;
    }

    /** Sends an empty signed post to our own address: "send the form as an object" means everything before it worked. */
    private function website(Integration $integration): string
    {
        $time = (string) now()->getTimestamp();
        $signature = Signature::of("{$time}.[]", $integration->credential('secret'));

        try {
            $response = Http::connectTimeout(5)->timeout(10)->withHeaders(['X-Timestamp' => $time, 'X-Signature' => $signature])->withBody('[]')->post(route('api.leads'));
        } catch (Throwable) {
            throw ValidationException::withMessages(['connection' => 'The CRM could not reach its own address '.route('api.leads').'. Check APP_URL and the SSL certificate.']);
        }

        if ($response->status() !== 422) {
            throw ValidationException::withMessages(['connection' => "The form address answered with error {$response->status()}. ".$response->json('message')]);
        }

        if ($this->turnstile->isOn($integration) && ! $this->turnstile->acceptsKey($integration)) {
            throw ValidationException::withMessages(['connection' => 'Cloudflare does not know the Turnstile secret key. Copy it again.']);
        }

        return 'The form address accepts signed posts';
    }

    private function mailbox(Integration $integration): string
    {
        try {
            $this->mailbox->check($integration);
        } catch (Throwable $exception) {
            Log::warning('Leads mailbox test failed: '.$exception->getMessage());
            $this->problems->handle($integration, self::MAILBOX_PROBLEM);

            throw ValidationException::withMessages(['connection' => self::MAILBOX_PROBLEM]);
        }

        return 'The mailbox opens. New emails are read every minute.';
    }

    private function meta(Integration $integration): string
    {
        $page = $this->graph->get($integration, $integration->setting('page_id'), ['fields' => 'name,instagram_business_account{username}']);
        $this->graph->post($integration, $integration->setting('page_id').'/subscribed_apps', ['subscribed_fields' => 'leadgen']);
        $integration->update(['settings' => ['page_name' => (string) ($page['name'] ?? ''), 'instagram' => (string) data_get($page, 'instagram_business_account.username')] + ($integration->settings ?? [])]);
        $forms = $this->refreshForms->handle($integration);

        return "Connected to {$page['name']} with {$forms} lead ".($forms === 1 ? 'form' : 'forms');
    }

    private function whatsApp(Integration $integration): string
    {
        $number = $this->whatsApp->number($integration);
        $integration->update(['settings' => ['display_number' => PhoneNumber::display(PhoneNumber::toE164((string) ($number['display_phone_number'] ?? ''))), 'verified_name' => (string) ($number['verified_name'] ?? '')] + ($integration->settings ?? [])]);

        // Messages reach the webhook only once the app is subscribed to the business account.
        $this->graph->post($integration, $integration->setting('business_account_id').'/subscribed_apps');
        $templates = $this->syncTemplates->handle($integration);

        return 'Connected to '.($number['verified_name'] ?? 'WhatsApp')." with {$templates} ".($templates === 1 ? 'template' : 'templates');
    }
}
