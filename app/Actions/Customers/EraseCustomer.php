<?php

namespace App\Actions\Customers;

use App\Actions\Activities\LogActivity;
use App\Actions\Bookings\AddBookingDocument;
use App\Domain\Support\PhoneNumber;
use App\Enums\ActivityType;
use App\Enums\EventStatus;
use App\Enums\ImportStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\InboundEvent;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Removes everything that says who a customer is, when they ask for it (India DPDP Act), also from the copies kept in
 * messages, files and logs. The leads stay, without a name, so past reports still add up. It cannot be undone.
 */
class EraseCustomer
{
    public const NAME = 'Erased customer';

    public function __construct(private readonly SetDoNotContact $doNotContact, private readonly LogActivity $log) {}

    public function handle(Customer $customer, User $actor): void
    {
        $files = DB::transaction(function () use ($customer, $actor) {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $this->check($customer);

            // Closes their open leads, frees units held for them and withdraws what they agreed to.
            $this->doNotContact->handle($customer, true, $actor);

            $known = array_filter([$customer->primary_phone, $customer->email]);
            $files = [...$this->eraseImports($customer), ...$this->eraseBookings($customer)];
            $this->eraseWork($customer);
            $this->eraseMessages($customer);
            $this->eraseCopies($customer, $known);

            // Not through the model: its audit entry would write down the old name and mobile once more.
            DB::table('customers')->where('id', $customer->id)->update(['name' => self::NAME, 'primary_phone' => PhoneNumber::ERASED.$customer->id, 'email' => null, 'erased_at' => now(), 'updated_at' => now()]);

            $this->log->handle($customer, ActivityType::Details, 'Personal data erased at the customer\'s request', $actor);
            activity('customers')->performedOn($customer)->causedBy($actor)->event('erased')->log("Erased the personal data of customer #{$customer->id}");

            return $files;
        }, 3);

        // Only once the change is certain: a file cannot be rolled back.
        Storage::disk(AddBookingDocument::DISK)->delete($files);
        $customer->refresh();
    }

    private function check(Customer $customer): void
    {
        $problem = match (true) {
            $customer->erased_at !== null => 'This customer was already erased',
            DB::table('bookings')->where('customer_id', $customer->id)->whereNull('deleted_at')->whereNull('cancelled_at')->exists() => 'They have a booking. The papers of a sale must be kept, so their data can only be erased after the booking is cancelled.',
            DB::table('bookings')->where('customer_id', $customer->id)->whereNull('deleted_at')->where('refund_amount', '>', 0)->whereNull('refunded_on')->exists() => 'A refund is still due to them. Record it on the booking first.',
            DB::table('import_rows')->join('imports', 'imports.id', '=', 'import_rows.import_id')->where('imports.status', ImportStatus::Running)->where('match_key', $customer->primary_phone)->exists() => 'An Excel import with this customer is running. Try again when it has finished.',
            default => null,
        };

        if ($problem) {
            throw ValidationException::withMessages(['customer' => $problem]);
        }
    }

    /** What people typed about them. Stages, dates, amounts and choices stay: they say nothing about who it was. */
    private function eraseWork(Customer $customer): void
    {
        $leads = $this->leads($customer);

        DB::table('leads')->where('customer_id', $customer->id)->update(['message' => null]);
        DB::table('lead_status_history')->whereIn('lead_id', $leads)->update(['note' => null]);
        DB::table('customer_requirements')->where('customer_id', $customer->id)->update(['notes' => null]);
        DB::table('follow_ups')->where('customer_id', $customer->id)->update(['title' => 'Follow-up', 'outcome' => null]);
        DB::table('site_visits')->where('customer_id', $customer->id)->update(['pickup_address' => null, 'note' => null, 'close_note' => null, 'check_in_latitude' => null, 'check_in_longitude' => null]);
        DB::table('visit_feedback')->whereIn('site_visit_id', DB::table('site_visits')->where('customer_id', $customer->id)->select('id'))->update(['liked' => null]);
        DB::table('partner_claims')->where('customer_id', $customer->id)->update(['reason' => null]);
        DB::table('custom_field_values')->where(fn (Builder $query) => $query->where('customer_id', $customer->id)->orWhereIn('lead_id', $leads))->delete();
        DB::table('activities')->where('customer_id', $customer->id)->update(['body' => null, 'meta' => null]);
        // These titles repeat what someone typed as the next step.
        DB::table('activities')->where('customer_id', $customer->id)->where('type', ActivityType::FollowUp)->update(['title' => 'Follow-up']);
    }

    private function eraseMessages(Customer $customer): void
    {
        // WhatsApp's message ids contain the phone number.
        DB::table('whatsapp_messages')->where('customer_id', $customer->id)->update(['body' => null, 'external_id' => null, 'problem' => null]);

        $events = DB::table('inbound_events')->whereIn('lead_id', $this->leads($customer))->pluck('id')->merge($this->unlinkedEvents($customer));
        DB::table('inbound_events')->whereIn('id', $events)->update(['payload' => null, 'title' => null, 'problem' => null, 'external_id' => DB::raw("if(external_id like 'wamid.%', concat('erased-', id), external_id)")]);
        DB::table('inbound_events')->whereIn('id', $events)->where('status', EventStatus::Review)->update(['status' => EventStatus::Ignored]);
    }

    /**
     * Enquiries that never became a lead. Their content is encrypted, so each has to be opened to see whose it is.
     *
     * @return Collection<int, int>
     */
    private function unlinkedEvents(Customer $customer): Collection
    {
        $digits = substr((string) preg_replace('/\D/', '', $customer->primary_phone), -10);
        $found = collect();

        InboundEvent::withTrashed()->whereNull('lead_id')->whereNotNull('payload')->select(['id', 'payload'])->chunkById(200, function (Collection $events) use ($digits, $customer, $found) {
            foreach ($events as $event) {
                $text = (string) json_encode($event->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                if (str_contains((string) preg_replace('/[\s()+-]/', '', $text), $digits) || ($customer->email && str_contains(mb_strtolower($text), $customer->email))) {
                    $found->push($event->id);
                }
            }
        });

        return $found;
    }

    /** @return list<string> files to delete */
    private function eraseImports(Customer $customer): array
    {
        $mine = fn (Builder $query) => $query->where('customer_id', $customer->id)->orWhere('match_key', $customer->primary_phone);
        $imports = DB::table('import_rows')->where($mine)->distinct()->pluck('import_id');

        // Rows waiting in a preview must not bring them back.
        DB::table('import_rows')->where($mine)->whereIn('import_id', DB::table('imports')->whereIn('status', [ImportStatus::Mapping, ImportStatus::Preview])->select('id'))->delete();
        DB::table('import_rows')->where($mine)->update(['data' => null, 'problems' => null, 'match_key' => null]);

        // The uploaded file has their row as well. The import itself no longer needs it.
        $files = DB::table('imports')->whereIn('id', $imports)->whereNotNull('path')->pluck('path')->all();
        DB::table('imports')->whereIn('id', $imports)->update(['path' => null]);

        return array_values($files);
    }

    /**
     * Cancelled bookings keep their amounts and dates.
     *
     * @return list<string> files to delete
     */
    private function eraseBookings(Customer $customer): array
    {
        $bookings = DB::table('bookings')->where('customer_id', $customer->id)->pluck('id');
        $documents = DB::table('booking_documents')->whereIn('booking_id', $bookings);
        $files = $documents->clone()->pluck('path')->all();

        $documents->clone()->update(['original_name' => 'Erased', 'deleted_at' => now()]);
        DB::table('booking_applicants')->whereIn('booking_id', $bookings)->update(['name' => self::NAME, 'relation' => null, 'phone' => null, 'email' => null]);
        DB::table('bookings')->whereIn('id', $bookings)->update(['cancel_reason' => null]);

        return array_values($files);
    }

    /**
     * The audit log keeps who did what and when, but not the old details. Alerts about them are deleted.
     *
     * @param  array<int, string>  $known  their mobile and email
     */
    private function eraseCopies(Customer $customer, array $known): void
    {
        $bookings = DB::table('bookings')->where('customer_id', $customer->id)->pluck('id');

        // The text of an entry can hold their name, also one they had before.
        DB::table('activity_log')->where('subject_type', $customer->getMorphClass())->where('subject_id', $customer->id)->update(['properties' => null, 'description' => 'Changed a customer who was erased later']);
        // Amounts and dates of a booking stay for the accounts. Typed reasons and file names go.
        DB::table('activity_log')->where('subject_type', (new Booking)->getMorphClass())->whereIn('subject_id', $bookings)->whereNotNull('properties')
            ->update(['properties' => DB::raw("json_remove(properties, '$.attributes.cancel_reason', '$.old.cancel_reason', '$.attributes.reason', '$.attributes.file', '$.old.file')")]);

        $links = [...$this->leads($customer)->pluck('id')->map(fn (int $id) => "/leads/{$id}"), ...$bookings->map(fn (int $id) => "/bookings/{$id}"), "/customers/{$customer->id}"];
        DB::table('notifications')->where(function (Builder $query) use ($customer, $links) {
            $query->whereIn(DB::raw("json_unquote(json_extract(data, '$.url'))"), $links);

            // Match alerts link to a project and name the customers in their text.
            foreach (['title', 'body'] as $part) {
                $query->orWhereRaw("json_unquote(json_extract(data, '$.{$part}')) like ?", ['%'.addcslashes($customer->name, '%_\\').'%']);
            }
        })->delete();

        foreach ($known as $detail) {
            $like = '%'.addcslashes($detail, '%_\\').'%';
            DB::table('activity_log')->where('properties', 'like', $like)->update(['properties' => null]);
            DB::table('failed_jobs')->where('payload', 'like', $like)->delete();
        }
    }

    private function leads(Customer $customer): Builder
    {
        return DB::table('leads')->where('customer_id', $customer->id)->select('id');
    }
}
