<?php

namespace App\Policies;

use App\Models\BookingDocument;
use App\Models\User;

/** Only people with "manage booking documents" ever open these files. */
class BookingDocumentPolicy
{
    public function view(User $actor, BookingDocument $document): bool
    {
        return $actor->can('manageDocuments', $document->booking);
    }

    public function delete(User $actor, BookingDocument $document): bool
    {
        return $actor->can('manageDocuments', $document->booking);
    }
}
