<?php

namespace App\Queries;

use App\Enums\CustomFieldEntity;
use App\Enums\SystemStage;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** The Customers list: everyone a person may see, narrowed by search, chip and owner. */
final class CustomerListQuery
{
    public const CHIPS = ['all' => 'All', 'open' => 'Has open lead', 'lost' => 'Lost', 'future' => 'Future prospect'];

    /**
     * @param  array<string, string>  $custom  by the form name of a custom field
     * @return Builder<Customer>
     */
    public function get(User $viewer, string $chip = 'all', string $search = '', string $owner = '', array $custom = []): Builder
    {
        return $this->filtered($viewer, $chip, $search, $owner, $custom)
            ->with(['owner', 'leads' => fn ($query) => $query->with(['stage', 'callStatus', 'project', 'source', 'partnerClaims', 'requirement'])->latest('id')])
            ->orderBy('name')->orderBy('id');
    }

    /**
     * @param  array<string, string>  $custom
     * @return array<string, int> how many customers each chip would show
     */
    public function counts(User $viewer, string $search = '', string $owner = '', array $custom = []): array
    {
        return collect(self::CHIPS)->map(fn (string $label, string $chip) => $this->filtered($viewer, $chip, $search, $owner, $custom)->count())->all();
    }

    /**
     * @param  array<string, string>  $custom
     * @return Builder<Customer>
     */
    private function filtered(User $viewer, string $chip, string $search, string $owner, array $custom): Builder
    {
        $query = Customer::query()->visibleTo($viewer)->whereNull('erased_at')
            ->tap(fn (Builder $query) => CustomFieldFilter::apply($query, CustomFieldEntity::Customer, $custom))
            ->when(trim($search) !== '', fn (Builder $query) => $query->where(fn (Builder $query) => CustomerSearch::apply($query, $search)))
            ->when($owner !== '', fn (Builder $query) => $owner === 'none' ? $query->whereNull('owner_id') : $query->where('owner_id', (int) $owner));

        return match ($chip) {
            'open' => $query->whereIn('id', Lead::query()->open()->select('customer_id')),
            // Lost and not back yet: someone with a newer open lead is being worked again.
            'lost' => $query->whereIn('id', Lead::query()->withMeaning(SystemStage::Lost)->select('customer_id'))
                ->whereNotIn('id', Lead::query()->open()->select('customer_id')),
            'future' => $query->whereIn('id', Lead::query()->open()->whereRelation('callStatus', 'system_key', 'call_status.future_prospect')->select('customer_id')),
            default => $query,
        };
    }
}
