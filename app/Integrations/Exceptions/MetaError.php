<?php

namespace App\Integrations\Exceptions;

use RuntimeException;

/** Facebook or WhatsApp refused a call. The message is safe to show; temporary ones are worth trying again. */
class MetaError extends RuntimeException
{
    public function __construct(string $message, public readonly bool $isTemporary = false)
    {
        parent::__construct($message);
    }
}
