<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A lead form of an advert: which project it is for and which CRM field each answer fills.
 *
 * @property int $id
 * @property int $integration_id
 * @property string $external_id
 * @property string $name
 * @property int|null $project_id
 * @property bool $is_active
 * @property list<array{key: string, label: string}>|null $questions
 * @property array<string, string>|null $field_map
 * @property int|null $month_count
 * @property-read Project|null $project
 */
#[Fillable(['integration_id', 'external_id', 'name', 'project_id', 'is_active', 'questions', 'field_map'])]
class LeadForm extends Model
{
    use SoftDeletes;

    /** A new form counts at once, so its first lead comes in. */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'questions' => 'array',
            'field_map' => 'array',
        ];
    }

    /** @return BelongsTo<Integration, $this> */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return HasMany<InboundEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(InboundEvent::class);
    }
}
