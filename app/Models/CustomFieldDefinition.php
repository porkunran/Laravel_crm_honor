<?php

namespace App\Models;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An extra detail an admin asks for on leads or customers.
 *
 * @property int $id
 * @property CustomFieldEntity $entity
 * @property CustomFieldType $type
 * @property string $label
 * @property int $sort_order
 * @property bool $is_active
 * @property-read Collection<int, CustomFieldOption> $options
 */
#[Fillable(['entity', 'type', 'label', 'sort_order', 'is_active'])]
class CustomFieldDefinition extends Model
{
    use LogsActivity, SoftDeletes;

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['entity' => CustomFieldEntity::class, 'type' => CustomFieldType::class, 'is_active' => 'boolean'];
    }

    /** @return HasMany<CustomFieldOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(CustomFieldOption::class, 'definition_id')->orderBy('sort_order')->orderBy('id');
    }

    /** The name of this field in forms and filters. */
    public function field(): string
    {
        return "f{$this->id}";
    }

    /** @return array<int, string> the choices offered now, and the hidden one a record already has */
    public function choices(?int $current = null): array
    {
        return $this->options->filter(fn (CustomFieldOption $option) => $option->is_active || $option->id === $current)->pluck('label', 'id')->all();
    }

    /** @param  Builder<CustomFieldDefinition>  $query */
    #[Scope]
    protected function shownOn(Builder $query, CustomFieldEntity $entity): void
    {
        $query->where('entity', $entity)->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master_data')->logOnly(['entity', 'type', 'label', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
