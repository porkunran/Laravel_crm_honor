<?php

namespace App\Models;

use App\Domain\Support\RequestReference;
use Spatie\Activitylog\Models\Activity;

/**
 * One line of the audit log. Entries are only ever added.
 *
 * @property string|null $ip
 * @property string|null $reference_id
 */
class AuditEntry extends Activity
{
    protected static function booted(): void
    {
        static::creating(function (AuditEntry $entry) {
            $entry->ip = request()->ip();
            $entry->reference_id = app(RequestReference::class)->value();
        });
    }
}
