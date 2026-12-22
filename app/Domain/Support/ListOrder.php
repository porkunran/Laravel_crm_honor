<?php

namespace App\Domain\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Moves one row of an ordered list a place up (-1) or down (+1) and renumbers the list. */
final class ListOrder
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $list  every row of the list the record is in
     * @param  TModel  $record
     * @return bool false when it is already first or last
     */
    public static function move(Builder $list, Model $record, int $direction): bool
    {
        return DB::transaction(function () use ($list, $record, $direction) {
            $ids = $list->clone()->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $from = array_search($record->getKey(), $ids, true);
            $to = $from + ($direction <=> 0);

            if ($from === false || ! isset($ids[$to])) {
                return false;
            }

            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];

            foreach ($ids as $index => $id) {
                $record->newQuery()->whereKey($id)->update(['sort_order' => $index + 1]);
            }

            return true;
        });
    }
}
