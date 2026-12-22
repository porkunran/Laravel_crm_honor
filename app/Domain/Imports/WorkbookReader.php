<?php

namespace App\Domain\Imports;

use App\Domain\Intake\NameMatcher;
use App\Enums\ImportKind;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/** Reads an uploaded .xlsx or .csv as text, keeping the row numbers people see in Excel. */
final class WorkbookReader
{
    public const MOST_ROWS = 5_000;

    private const MOST_COLUMNS = 60;

    /**
     * @return array<string, array{headings: list<string>, rows: array<int, list<string>>}> by our sheet key
     */
    public function read(ImportKind $kind, string $path): array
    {
        $sheets = ImportColumns::sheets($kind);

        try {
            $reader = IOFactory::createReaderForFile($path, [IOFactory::READER_XLSX, IOFactory::READER_CSV]);
            $reader->setReadDataOnly(true);
            $reader->setReadFilter(new class(self::MOST_ROWS + 2, self::MOST_COLUMNS) implements IReadFilter
            {
                public function __construct(private readonly int $rows, private readonly int $columns) {}

                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row <= $this->rows && Coordinate::columnIndexFromString($columnAddress) <= $this->columns;
                }
            });

            if ($reader instanceof Csv) {
                $reader->setInputEncoding(Csv::guessEncoding($path));
            }

            $book = $reader->load($path);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['file' => "This file can't be read. Save it as .xlsx or .csv and upload it again."]);
        }

        $found = [];

        foreach ($sheets as $key => $sheet) {
            $worksheet = count($sheets) === 1 ? $book->getSheet(0) : collect($book->getAllSheets())->first(fn (Worksheet $worksheet) => NameMatcher::key($worksheet->getTitle()) === NameMatcher::key($sheet['title']));

            if ($worksheet) {
                $found[$key] = self::sheet($worksheet);
            }
        }

        $book->disconnectWorksheets();
        $total = array_sum(array_map(fn (array $sheet) => count($sheet['rows']), $found));

        if ($found === []) {
            throw ValidationException::withMessages(['file' => 'The file needs sheets named '.implode(', ', array_column($sheets, 'title')).'. Download the template and copy your data into it.']);
        }

        if ($total === 0 || $total > self::MOST_ROWS) {
            throw ValidationException::withMessages(['file' => $total === 0 ? 'The file has no rows below the headings' : 'The file has more than 5,000 rows. Split it into smaller files.']);
        }

        return $found;
    }

    /** @return array{headings: list<string>, rows: array<int, list<string>>} */
    private static function sheet(Worksheet $worksheet): array
    {
        $lastColumn = min(self::MOST_COLUMNS, Coordinate::columnIndexFromString($worksheet->getHighestDataColumn()));
        $rows = [];

        for ($row = 1, $last = $worksheet->getHighestDataRow(); $row <= $last; $row++) {
            $cells = [];

            for ($column = 1; $column <= $lastColumn; $column++) {
                $cells[] = $worksheet->cellExists([$column, $row]) ? self::text($worksheet->getCell([$column, $row])) : '';
            }

            if (array_filter($cells, fn (string $cell) => $cell !== '')) {
                $rows[$row] = $cells;
            }
        }

        // The headings are the first row with anything in it.
        $first = array_key_first($rows);
        $headings = $first === null ? [] : $rows[$first];
        unset($rows[$first]);

        return ['headings' => $headings, 'rows' => $rows];
    }

    /** A mobile typed as a number must not turn into 9.84E+9. Formulas give the result Excel last saved. */
    private static function text(Cell $cell): string
    {
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();

        return match (true) {
            is_bool($value) => $value ? 'Yes' : 'No',
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => number_format($value, 0, '', ''),
            is_scalar($value) || $value instanceof \Stringable => trim(mb_scrub(mb_substr((string) $value, 0, 5000), 'UTF-8')),
            default => '',
        };
    }
}
