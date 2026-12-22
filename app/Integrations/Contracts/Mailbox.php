<?php

namespace App\Integrations\Contracts;

use App\Integrations\Mail\IncomingMail;
use App\Models\Integration;
use Closure;

interface Mailbox
{
    /**
     * Hands over each unread email, and marks it read only after it has been kept.
     *
     * @param  Closure(IncomingMail): void  $keep
     */
    public function eachUnread(Integration $integration, Closure $keep): void;

    /** Signs in and opens the folder. Throws when it can't. */
    public function check(Integration $integration): void;
}
