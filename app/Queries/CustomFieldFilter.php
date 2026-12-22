<?php

namespace App\Queries;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Narrows a list of leads or customers by their custom fields. */
final class CustomFieldFilter
{
    /** A filter is named after its field: f12 for text and choices, f12_from and f12_to for numbers and dates. */
    private const NAME = '/^f(\d+)(?:_(from|to))?$/';

    /**
     * Keeps only what names a custom field, from an address or a saved filter.
     *
     * @param  array<array-key, mixed>  $filters
     * @return array<string, string>
     */
    public static function only(array $filters): array
    {
        $found = [];

        foreach ($filters as $name => $value) {
            if (is_scalar($value) && trim((string) $value) !== '' && preg_match(self::NAME, (string) $name) === 1) {
                $found[(string) $name] = trim((string) $value);
            }
        }

        return $found;
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  array<array-key, mixed>  $filters
     */
    public static function apply(Builder $query, CustomFieldEntity $entity, array $filters): void
    {
        $filters = self::only($filters);

        if ($filters === []) {
            return;
        }

        $ids = array_map(fn (string $name) => (int) preg_replace('/\D/', '', $name), array_keys($filters));

        foreach (CustomFieldDefinition::query()->shownOn($entity)->whereKey($ids)->get() as $definition) {
            $column = $definition->type->column();
            $name = $definition->field();
            $conditions = array_filter(match ($definition->type) {
                CustomFieldType::Text => [isset($filters[$name]) ? [$column, 'like', '%'.addcslashes($filters[$name], '%_\\').'%'] : null],
                CustomFieldType::Choice => [isset($filters[$name]) ? [$column, '=', (int) $filters[$name]] : null],
                default => [self::bound($definition, '>=', $filters["{$name}_from"] ?? null), self::bound($definition, '<=', $filters["{$name}_to"] ?? null)],
            });

            if ($conditions) {
                $query->whereIn($query->getModel()->getQualifiedKeyName(), CustomFieldValue::query()->where('definition_id', $definition->id)->where(array_values($conditions))->select($entity->column()));
            }
        }
    }

    /**
     * Half-typed numbers and dates are left out instead of breaking the list.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    private static function bound(CustomFieldDefinition $definition, string $operator, ?string $value): ?array
    {
        $isValid = $definition->type === CustomFieldType::Number ? is_numeric($value)
            : preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $value, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);

        return $isValid ? [$definition->type->column(), $operator, (string) $value] : null;
    }
}
