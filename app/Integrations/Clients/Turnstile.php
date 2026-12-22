<?php

namespace App\Integrations\Clients;

use App\Models\Integration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Cloudflare's check that a person, not a program, fills in the ready-made form. */
class Turnstile
{
    private const URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function isOn(Integration $integration): bool
    {
        return $integration->setting('turnstile_site_key') !== '' && $integration->credential('turnstile_secret_key') !== '';
    }

    /** When Cloudflare can't be reached the enquiry comes in: a lost customer costs more than a spam lead. */
    public function passes(Integration $integration, string $answer): bool
    {
        if ($answer === '') {
            return false;
        }

        $result = $this->ask($integration, $answer);

        if (isset($result['success']) && ! $result['success'] && array_intersect((array) ($result['error-codes'] ?? []), ['invalid-input-secret', 'missing-input-secret', 'internal-error', 'bad-request'])) {
            Log::warning('Turnstile could not check a form: '.implode(', ', (array) $result['error-codes']));

            return true;
        }

        return (bool) ($result['success'] ?? true);
    }

    public function acceptsKey(Integration $integration): bool
    {
        return ! in_array('invalid-input-secret', (array) ($this->ask($integration, 'test')['error-codes'] ?? []), true);
    }

    /** @return array<string, mixed> empty when there is no answer */
    private function ask(Integration $integration, string $answer): array
    {
        try {
            return (array) Http::asForm()->connectTimeout(3)->timeout(6)->post(self::URL, ['secret' => $integration->credential('turnstile_secret_key'), 'response' => $answer])->json();
        } catch (Throwable $exception) {
            Log::warning('Turnstile did not answer: '.$exception->getMessage());

            return [];
        }
    }
}
