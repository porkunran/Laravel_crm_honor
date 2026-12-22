<?php

namespace App\Actions\Customers;

use App\Models\Consent;
use App\Models\Customer;
use App\Models\User;

/** Notes where and when a customer agreed to messages on a channel. The first record stands. */
class RecordConsent
{
    public function handle(Customer $customer, string $channel, string $source, ?User $actor): Consent
    {
        return $customer->consents()->where('channel', $channel)->whereNull('withdrawn_at')->first()
            ?? $customer->consents()->create(['channel' => $channel, 'source' => mb_substr($source, 0, 150), 'recorded_by' => $actor?->id, 'given_at' => now()]);
    }
}
