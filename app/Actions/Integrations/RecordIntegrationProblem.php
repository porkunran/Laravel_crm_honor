<?php

namespace App\Actions\Integrations;

use App\Events\IntegrationFailed;
use App\Models\Integration;

/** Shows what is wrong with a connection, and alerts the admins once when it starts. */
class RecordIntegrationProblem
{
    public function handle(Integration $integration, string $problem): void
    {
        $isNew = $integration->last_error === null;
        $integration->update(['last_error' => mb_substr($problem, 0, 500), 'last_error_at' => now()]);

        if ($isNew && $integration->is_enabled) {
            event(new IntegrationFailed($integration, $problem));
        }
    }

    public function clear(Integration $integration): void
    {
        if ($integration->last_error !== null) {
            $integration->update(['last_error' => null, 'last_error_at' => null]);
        }
    }
}
