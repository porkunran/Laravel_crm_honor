<?php

namespace App\Enums;

enum FollowUpStatus: string
{
    case Open = 'open';
    case Done = 'done';
    case Moved = 'moved';
    case Cancelled = 'cancelled';
}
