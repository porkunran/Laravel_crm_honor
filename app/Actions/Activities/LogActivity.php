<?php

namespace App\Actions\Activities;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Adds one line to the customer's timeline. Every other Action records its work through this. */
class LogActivity
{
    /** @param  array<string, mixed>  $meta */
    public function handle(Customer|Lead $on, ActivityType $type, string $title, ?User $actor, ?string $body = null, ?string $chip = null, array $meta = []): Activity
    {
        return DB::transaction(function () use ($on, $type, $title, $actor, $body, $chip, $meta) {
            $activity = Activity::create([
                'customer_id' => $on instanceof Lead ? $on->customer_id : $on->id,
                'lead_id' => $on instanceof Lead ? $on->id : null,
                'user_id' => $actor?->id,
                'type' => $type,
                'title' => Str::limit($title, 190),
                'chip' => $chip,
                'body' => trim((string) $body) ?: null,
                'meta' => $meta ?: null,
                'occurred_at' => now(),
            ]);

            // Only what people do keeps a lead from going stale; system events don't.
            if ($on instanceof Lead && $actor) {
                $on->update(['last_activity_at' => now()]);
            }

            return $activity;
        });
    }
}
