<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property bool $is_system
 */
#[Fillable(['key', 'name', 'is_system'])]
class MasterDataGroup extends Model
{
    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    /** @return HasMany<MasterDataOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(MasterDataOption::class, 'group_id')->orderBy('sort_order')->orderBy('id');
    }
}
