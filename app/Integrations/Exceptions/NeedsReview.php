<?php

namespace App\Integrations\Exceptions;

use RuntimeException;

/** Someone has to look at this event; the message says why, in words an admin can act on. */
class NeedsReview extends RuntimeException {}
