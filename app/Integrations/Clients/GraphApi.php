<?php

namespace App\Integrations\Clients;

use App\Integrations\Exceptions\MetaError;
use App\Models\Integration;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Calls to Meta's Graph API, used by Lead Ads and WhatsApp. Every failure becomes a MetaError with a clear message. */
class GraphApi
{
    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(Integration $integration, string $path, array $query = []): array
    {
        return $this->send($integration, fn (PendingRequest $http, array $proof) => $http->get($path, $query + $proof));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function post(Integration $integration, string $path, array $data = []): array
    {
        return $this->send($integration, fn (PendingRequest $http, array $proof) => $http->post($path, $data + $proof));
    }

    /**
     * @param  Closure(PendingRequest, array<string, string>): Response  $call
     * @return array<string, mixed>
     */
    private function send(Integration $integration, Closure $call): array
    {
        $token = $integration->credential('access_token');
        $secret = $integration->credential('app_secret');

        if ($token === '') {
            throw new MetaError('The access token is missing. Add it under Settings › Integrations.');
        }

        $http = Http::baseUrl('https://graph.facebook.com/'.config('services.meta.graph_version'))->withToken($token)->acceptJson()->connectTimeout(5)->timeout(15);

        try {
            $response = $call($http, $secret === '' ? [] : ['appsecret_proof' => hash_hmac('sha256', $token, $secret)]);
        } catch (ConnectionException) {
            throw new MetaError("Meta didn't answer. The CRM will try again.", isTemporary: true);
        }

        if ($response->successful()) {
            return (array) $response->json();
        }

        $code = (int) $response->json('error.code');
        $said = trim((string) ($response->json('error.error_user_msg') ?? $response->json('error.message')));

        throw new MetaError(match (true) {
            $code === 190 => 'The access token has expired or was withdrawn. Create a new one in Meta and save it here.',
            in_array($code, [10, 200, 294], true) => 'Meta says a permission is missing: '.$said,
            default => 'Meta refused the request'.($said !== '' ? ": {$said}" : " (error {$response->status()})"),
        }, isTemporary: $response->serverError() || $response->status() === 429 || in_array($code, [1, 2, 4, 17, 32, 613, 80007, 130429], true));
    }
}
