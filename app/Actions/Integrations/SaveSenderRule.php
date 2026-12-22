<?php

namespace App\Actions\Integrations;

use App\Models\Integration;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Tells the inbox that emails from another address also come from a portal. */
class SaveSenderRule
{
    public function handle(Integration $integration, string $pattern, string $portal, User $actor): void
    {
        $this->change($integration, $actor, "Sender rule added: {$pattern}", fn (array $rules) => [...$this->without($rules, $pattern), ['pattern' => mb_strtolower(trim($pattern)), 'portal' => $portal]]);
    }

    public function remove(Integration $integration, string $pattern, User $actor): void
    {
        $this->change($integration, $actor, "Sender rule removed: {$pattern}", fn (array $rules) => $this->without($rules, $pattern));
    }

    /** @param  callable(list<array{pattern: string, portal: string}>): list<array{pattern: string, portal: string}>  $change */
    private function change(Integration $integration, User $actor, string $log, callable $change): void
    {
        DB::transaction(function () use ($integration, $actor, $log, $change) {
            $integration = Integration::query()->lockForUpdate()->findOrFail($integration->id);
            $settings = $integration->settings ?? [];
            $integration->update(['settings' => ['senders' => $change($settings['senders'] ?? [])] + $settings]);
            activity('integrations')->performedOn($integration)->causedBy($actor)->event('updated')->log($log);
        });
    }

    /**
     * @param  list<array{pattern: string, portal: string}>  $rules
     * @return list<array{pattern: string, portal: string}>
     */
    private function without(array $rules, string $pattern): array
    {
        return array_values(array_filter($rules, fn (array $rule) => $rule['pattern'] !== mb_strtolower(trim($pattern))));
    }
}
