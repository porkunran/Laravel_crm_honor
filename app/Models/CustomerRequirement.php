<?php

namespace App\Models;

use App\Domain\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $customer_id
 * @property int|null $bhk
 * @property int|null $budget_min
 * @property int|null $budget_max
 * @property int|null $area_min_sqft
 * @property int|null $area_max_sqft
 * @property string|null $rate_max
 * @property int|null $purpose_id
 * @property int|null $timeline_id
 * @property string|null $notes
 * @property bool $is_active
 * @property int|null $fulfilled_by_booking_id
 * @property-read Customer $customer
 * @property-read MasterDataOption|null $purpose
 * @property-read MasterDataOption|null $timeline
 * @property-read Collection<int, Locality> $localities
 */
#[Fillable(['customer_id', 'bhk', 'budget_min', 'budget_max', 'area_min_sqft', 'area_max_sqft', 'rate_max', 'purpose_id', 'timeline_id', 'notes', 'is_active', 'fulfilled_by_booking_id'])]
class CustomerRequirement extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'rate_max' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function purpose(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'purpose_id')->withTrashed();
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function timeline(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'timeline_id')->withTrashed();
    }

    /** @return BelongsToMany<Locality, $this> */
    public function localities(): BelongsToMany
    {
        return $this->belongsToMany(Locality::class, 'requirement_localities', 'requirement_id', 'locality_id');
    }

    /** Everything that matters to matching is equal; the notes may differ. */
    public function isSameNeedAs(self $other): bool
    {
        $facts = fn (self $need) => [...array_map(fn (string $column) => $need->getAttribute($column), ['bhk', 'budget_min', 'budget_max', 'area_min_sqft', 'area_max_sqft', 'rate_max', 'purpose_id', 'timeline_id']), array_values($need->localities->sortBy('id')->modelKeys())];

        return $facts($this) === $facts($other);
    }

    public function budgetLabel(): ?string
    {
        return match (true) {
            $this->budget_min && $this->budget_max && $this->budget_min !== $this->budget_max => Money::short($this->budget_min).' – '.Money::short($this->budget_max),
            (bool) $this->budget_max => ($this->budget_min ? '' : 'Up to ').Money::short($this->budget_max),
            (bool) $this->budget_min => 'From '.Money::short($this->budget_min),
            default => null,
        };
    }

    public function bhkLabel(): ?string
    {
        return $this->bhk ? $this->bhk.($this->bhk >= 4 ? '+' : '').' BHK' : null;
    }

    public function areaLabel(): ?string
    {
        $sizes = array_map(fn (int $area) => number_format($area), array_filter([$this->area_min_sqft, $this->area_max_sqft]));

        return $sizes ? implode(' – ', array_unique($sizes)).' sq ft saleable' : null;
    }

    /** One line such as "2 BHK · OMR · ₹40 L – ₹45 L". */
    public function summary(): string
    {
        return implode(' · ', array_filter([$this->bhkLabel(), $this->localities->pluck('name')->implode(', '), $this->budgetLabel()]));
    }
}
