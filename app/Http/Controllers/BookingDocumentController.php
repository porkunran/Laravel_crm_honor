<?php

namespace App\Http\Controllers;

use App\Actions\Bookings\AddBookingDocument;
use App\Models\Booking;
use App\Models\BookingDocument;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The only way to a KYC file: checks the permission, writes the audit log, then sends it as a download. */
class BookingDocumentController
{
    public function __invoke(Request $request, Booking $booking, BookingDocument $document): StreamedResponse
    {
        Gate::authorize('view', $document);
        $disk = Storage::disk(AddBookingDocument::DISK);
        abort_unless($disk->exists($document->path), 404);

        /** @var User $user */
        $user = $request->user();
        activity('bookings')->performedOn($booking)->causedBy($user)->event('document_downloaded')
            ->withProperties(['attributes' => ['document' => $document->type->label, 'file' => $document->original_name]])->log("Downloaded {$document->type->label} of {$booking->code}");

        return $disk->download($document->path, $document->original_name, ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }
}
