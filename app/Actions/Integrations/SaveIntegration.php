<?php

namespace App\Actions\Integrations;

use App\Enums\IntegrationKind;
use App\Models\Integration;
use App\Models\User;
use App\Rules\IntegrationRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Saves a connection. A secret left empty keeps the stored one; the log names what changed, never the values. */
class SaveIntegration
{
    /** @param  array<string, string|null>  $data  the fields of IntegrationRules::fields() */
    public function handle(IntegrationKind $kind, array $data, bool $enabled, User $actor): Integration
    {
        return DB::transaction(function () use ($kind, $data, $enabled, $actor) {
            $integration = Integration::query()->lockForUpdate()->find(Integration::of($kind)->id) ?? Integration::of($kind);
            $settings = $integration->settings ?? [];
            $credentials = $integration->credentials ?? [];
            $changed = [];

            foreach (IntegrationRules::fields($kind) as $name => $field) {
                $value = trim((string) ($data[$name] ?? ''));
                $store = $field['secret'] ? 'credentials' : 'settings';

                if (($field['secret'] && $value === '') || (string) (${$store}[$name] ?? '') === $value) {
                    continue;
                }

                ${$store}[$name] = $value;
                $changed[] = $field['label'];
            }

            $generated = IntegrationRules::GENERATED[$kind->value] ?? null;

            if ($generated && empty($credentials[$generated])) {
                $credentials[$generated] = Str::random(40);
            }

            if ($integration->is_enabled !== $enabled) {
                $changed[] = $enabled ? 'Switched on' : 'Switched off';
            }

            $integration->fill(['settings' => $settings, 'credentials' => $credentials, 'is_enabled' => $enabled] + ($enabled ? [] : ['last_error' => null, 'last_error_at' => null]));

            if ($enabled && $integration->connected_at === null) {
                $integration->fill(['connected_at' => now(), 'connected_by' => $actor->id]);
            }

            $integration->save();

            if ($changed) {
                activity('integrations')->performedOn($integration)->causedBy($actor)->event('updated')->withProperties(['attributes' => ['changed' => implode(', ', $changed)]])->log("{$kind->label()} connection changed");
            }

            return $integration;
        });
    }

    /** A new website secret or verify token. The old one stops working at once. */
    public function renewSecret(Integration $integration, User $actor): void
    {
        $name = IntegrationRules::GENERATED[$integration->kind->value];
        $integration->update(['credentials' => [$name => Str::random(40)] + ($integration->credentials ?? [])]);

        activity('integrations')->performedOn($integration)->causedBy($actor)->event('updated')->withProperties(['attributes' => ['changed' => 'New secret']])->log("{$integration->kind->label()} secret renewed");
    }
}
