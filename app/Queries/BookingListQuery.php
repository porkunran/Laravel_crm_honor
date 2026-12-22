<?php

namespace App\Queries;

use App\Domain\Bookings\RequiredDocuments;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Bookings for the list page and Home, narrowed by chip, project and search. */
final readonly class BookingListQuery
{
    public const CHIPS = ['active' => 'Active', 'overdue' => 'Payment overdue', 'documents' => 'Documents missing', 'refunds' => 'Refund to pay', 'cancelled' => 'Cancelled'];

    public function __construct(private RequiredDocuments $documents) {}

    /** @return Builder<Booking> newest first */
    public function get(User $viewer, string $chip, string $search = '', ?int $projectId = null): Builder
    {
        $term = trim($search);
        $digits = (string) preg_replace('/\D+/', '', $term);

        return Booking::query()->visibleTo($viewer)->tap(fn (Builder $query) => $this->narrow($query, $chip))
            ->when($projectId, fn (Builder $query, int $id) => $query->where('project_id', $id))
            ->when($term !== '', fn (Builder $query) => $query->where(function (Builder $match) use ($term, $digits) {
                $match->whereLike('unit_label', "%{$term}%")->orWhereHas('customer', fn (Builder $customer) => $customer->whereLike('name', "%{$term}%")
                    ->when(strlen($digits) >= 4, fn (Builder $query) => $query->orWhereLike('primary_phone', "%{$digits}%")));

                if (preg_match('/^BK-?0*(\d+)$/i', $term, $code) === 1) {
                    $match->orWhere('id', (int) $code[1]);
                }
            }))
            ->orderByDesc('booked_on')->orderByDesc('id');
    }

    /** @return array<string, int> */
    public function counts(User $viewer): array
    {
        return array_map(fn (string $chip) => Booking::query()->visibleTo($viewer)->tap(fn (Builder $query) => $this->narrow($query, $chip))->count(), array_combine(array_keys(self::CHIPS), array_keys(self::CHIPS)));
    }

    /** @param  Builder<Booking>  $query */
    private function narrow(Builder $query, string $chip): void
    {
        match ($chip) {
            'overdue' => self::whereOverdue($query),
            'documents' => $this->documents->whereMissing($query),
            'refunds' => $query->whereNotNull('cancelled_at')->where('refund_amount', '>', 0)->whereNull('refunded_on'),
            'cancelled' => $query->whereNotNull('cancelled_at'),
            default => $query->active(),
        };
    }

    /**
     * The same sum as BookingLedger: money received fills the milestones from the top, so one is
     * overdue when everything up to it comes to more than what was received.
     *
     * @param  Builder<Booking>  $query
     */
    public static function whereOverdue(Builder $query): void
    {
        $query->active()->whereRaw('exists (
            select 1 from payment_milestones due where due.booking_id = bookings.id and due.deleted_at is null and due.due_on < ?
            and (select sum(upto.amount) from payment_milestones upto where upto.booking_id = bookings.id and upto.deleted_at is null and upto.sort_order <= due.sort_order)
              > (select coalesce(sum(payments.amount), 0) from payments where payments.booking_id = bookings.id and payments.deleted_at is null))', [today()->toDateString()]);
    }
}
