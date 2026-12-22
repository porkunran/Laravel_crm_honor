<?php

namespace App\Models;

use App\Enums\VisitInterest;
use App\Enums\VisitNextStep;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $site_visit_id
 * @property VisitInterest $interest
 * @property string|null $liked
 * @property int|null $decision_maker_id
 * @property bool|null $needs_loan
 * @property int|null $loan_amount
 * @property VisitNextStep $next_step
 * @property-read SiteVisit $visit
 * @property-read MasterDataOption|null $decisionMaker
 */
#[Fillable(['site_visit_id', 'interest', 'liked', 'decision_maker_id', 'needs_loan', 'loan_amount', 'next_step', 'created_by'])]
class VisitFeedback extends Model
{
    use SoftDeletes;

    protected $table = 'visit_feedback';

    protected function casts(): array
    {
        return ['interest' => VisitInterest::class, 'next_step' => VisitNextStep::class, 'needs_loan' => 'boolean'];
    }

    /** @return BelongsTo<SiteVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(SiteVisit::class, 'site_visit_id');
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function decisionMaker(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'decision_maker_id')->withTrashed();
    }

    /** @return BelongsToMany<MasterDataOption, $this> */
    public function objections(): BelongsToMany
    {
        return $this->belongsToMany(MasterDataOption::class, 'objection_visit_feedback', 'visit_feedback_id', 'objection_id')->withTrashed();
    }

    /** @return BelongsToMany<Unit, $this> */
    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'unit_visit_feedback', 'visit_feedback_id', 'unit_id')->withTrashed();
    }
}
