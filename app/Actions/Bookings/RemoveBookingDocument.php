<?php

namespace App\Actions\Bookings;

use App\Models\BookingDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Takes a wrong file off the booking. The record stays; the file is kept until the customer is erased. */
class RemoveBookingDocument
{
    public function handle(BookingDocument $document, User $actor): void
    {
        DB::transaction(function () use ($document, $actor) {
            $document->delete();
            activity('bookings')->performedOn($document->booking)->causedBy($actor)->event('document_removed')->withProperties(['old' => ['document' => $document->type->label]])->log("Removed {$document->type->label} from {$document->booking->code}");
        });
    }
}
