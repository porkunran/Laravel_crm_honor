<?php

namespace App\Models;

use App\Enums\EventOutcome;
use App\Enums\EventStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One thing a source sent us, kept exactly as it arrived until it has been turned into a lead.
 *
 * @property int $id
 * @property int $integration_id
 * @property string $external_id
 * @property string|null $source_key
 * @property int|null $lead_form_id
 * @property string|null $form_name
 * @property string|null $title
 * @property array<string, mixed>|null $payload
 * @property EventStatus $status
 * @property EventOutcome|null $outcome
 * @property string|null $problem
 * @property int $attempts
 * @property int|null $lead_id
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $processed_at
 * @property-read Integration $integration
 * @property-read Lead|null $lead
 * @property-read LeadForm|null $form
 */
#[Fillable(['integration_id', 'external_id', 'source_key', 'lead_form_id', 'form_name', 'title', 'payload', 'status', 'outcome', 'problem', 'attempts', 'lead_id', 'resolved_by', 'received_at', 'processed_at'])]
class InboundEvent extends Model
{
    use SoftDeletes;

    protected $attributes = ['status' => 'received', 'attempts' => 0];

    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'status' => EventStatus::class,
            'outcome' => EventOutcome::class,
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Integration, $this> */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<LeadForm, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(LeadForm::class, 'lead_form_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by')->withTrashed();
    }
}
