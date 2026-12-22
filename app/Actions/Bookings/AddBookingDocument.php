<?php

namespace App\Actions\Bookings;

use App\Actions\Activities\LogActivity;
use App\Domain\Bookings\BookingLock;
use App\Enums\ActivityType;
use App\Models\Booking;
use App\Models\BookingDocument;
use App\Models\MasterDataOption;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Keeps a KYC or booking file on the private disk, under a name nobody can guess. */
class AddBookingDocument
{
    /** storage/app/private: outside the web root, so only DocumentController can hand a file out. */
    public const DISK = 'local';

    public function __construct(private readonly LogActivity $log) {}

    public function handle(Booking $booking, MasterDataOption $type, UploadedFile $file, User $actor): BookingDocument
    {
        $path = (string) $file->store("bookings/{$booking->id}", self::DISK);

        try {
            return DB::transaction(function () use ($booking, $type, $file, $path, $actor) {
                $booking = BookingLock::active($booking);
                $document = $booking->documents()->create([
                    'type_id' => $type->id, 'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), -200), 'mime' => (string) $file->getMimeType(), 'size' => (int) $file->getSize(), 'uploaded_by' => $actor->id,
                ]);

                // The timeline is read by more people than the files, so it names only the kind.
                $this->log->handle($booking->lead, ActivityType::Booking, "Document added: {$type->label}", $actor);
                activity('bookings')->performedOn($booking)->causedBy($actor)->event('document_added')->withProperties(['attributes' => ['document' => $type->label]])->log("Added {$type->label} to {$booking->code}");

                return $document;
            });
        } catch (Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);

            throw $exception;
        }
    }
}
