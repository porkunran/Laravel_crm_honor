<?php

namespace Database\Seeders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Seeders run on every release, so they only add rows. What an admin changed, hid or removed stays as it is. */
trait AddsMissingRows
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $rows  removed rows included, so they are not added again
     * @param  array<string, mixed>  $same  how to spot a row an admin already added by hand; it only gets the key
     * @param  array<string, mixed>  $values
     * @return TModel
     */
    protected function addMissing(Builder $rows, string $systemKey, array $same, array $values): Model
    {
        $row = $rows->clone()->where('system_key', $systemKey)->first();

        if ($row === null && $row = $rows->clone()->whereNull('system_key')->where($same)->first()) {
            $row->forceFill(['system_key' => $systemKey])->saveQuietly();
        }

        return $row ?? $rows->getModel()->newQuery()->create(['system_key' => $systemKey] + $same + $values);
    }
}
