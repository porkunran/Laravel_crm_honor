<?php

namespace App\Domain\Imports;

use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

/** What checking one row found: its problems, or the values to save. */
final class RowCheck
{
    private const MONTHS = ['', 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

    /** @var list<array{field: string, message: string, fix?: array{label: string, values: array<string, string>}}> */
    public array $problems = [];

    /** @var array<string, mixed> */
    public array $values = [];

    /** What makes two rows the same thing. */
    public ?string $matchKey = null;

    public bool $isExisting = false;

    /** Two rows with the same value are one record; the match key when not set. */
    public ?string $sameKey = null;

    /** @param  array<string, string>|null  $fix  the cells a one-tap fix would change */
    public function problem(string $field, string $message, ?string $fixLabel = null, ?array $fix = null): void
    {
        $this->problems[] = ['field' => $field, 'message' => $message] + ($fixLabel !== null && $fix ? ['fix' => ['label' => $fixLabel, 'values' => $fix]] : []);
    }

    /** dd/mm/yyyy, 5 Mar 2024 or 2024-03-05, with a time or not, or the number Excel stores for a date. */
    public static function date(string $text): ?CarbonImmutable
    {
        if (is_numeric($text) && (float) $text > 20_000 && (float) $text < 80_000) {
            return CarbonImmutable::parse(Date::excelToDateTimeObject((float) $text)->format('Y-m-d H:i:s'));
        }

        $text = (string) preg_replace('/\s+/', ' ', str_replace(['-', '.', ','], ['/', '/', ' '], trim($text)));

        // As other programs export them: the year first, or the month by name.
        $text = (string) preg_replace('#^(\d{4})/(\d{1,2})/(\d{1,2})(?:T| |$)#', '$3/$2/$1 ', $text);
        $text = (string) preg_replace_callback('#^(\d{1,2})[/ ]+([a-z]{3})[a-z]*[/ ]+(\d{2,4})(?= |$)#i', fn (array $parts) => $parts[1].'/'.(int) array_search(strtolower($parts[2]), self::MONTHS, true).'/'.$parts[3], $text);

        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{2}|\d{4})(?: (.+))?$#', trim($text), $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[1], $year = (int) $parts[3] + (strlen($parts[3]) === 2 ? 2000 : 0))) {
            return null;
        }

        try {
            return CarbonImmutable::parse(sprintf('%04d-%02d-%02d %s', $year, $parts[2], $parts[1], $parts[4] ?? '00:00'));
        } catch (Throwable) {
            return null;
        }
    }
}
