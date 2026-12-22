<?php

namespace App\Models;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\Theme;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property int|null $team_id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $whatsapp_phone
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property bool $is_active
 * @property bool $takes_new_leads
 * @property Carbon|null $last_login_at
 * @property Theme $theme
 * @property-read Team|null $team
 */
#[Fillable(['team_id', 'name', 'email', 'phone', 'whatsapp_phone', 'password', 'is_active', 'takes_new_leads', 'theme'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'takes_new_leads' => 'boolean',
            'last_assigned_at' => 'datetime',
            'last_login_at' => 'datetime',
            'theme' => Theme::class,
        ];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasMany<Team, $this> */
    public function managedTeams(): HasMany
    {
        return $this->hasMany(Team::class, 'manager_id');
    }

    /**
     * The people whose records this viewer may see: admins all, managers their team, others only themselves.
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->can(PermissionName::ManageUsers->value)) {
            return;
        }

        $query->where(function (Builder $query) use ($viewer) {
            $query->whereKey($viewer->getKey());

            if ($viewer->can(PermissionName::ViewTeam->value)) {
                $query->orWhereIn('team_id', Team::query()->where('manager_id', $viewer->getKey())->select('id'));
            }
        });
    }

    public function roleName(): ?RoleName
    {
        return RoleName::tryFrom((string) $this->getRoleNames()->first());
    }

    public function mustUseTwoFactor(): bool
    {
        return $this->roleName()?->requiresTwoFactor() ?? false;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('users')
            ->logOnly(['name', 'email', 'phone', 'whatsapp_phone', 'team.name', 'is_active', 'takes_new_leads'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
