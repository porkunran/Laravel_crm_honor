<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** A CSV that Excel opens correctly: names in Tamil stay readable, and nothing typed by a customer runs as a formula. */
final class CsvFile
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string>>  $rows
     */
    public static function download(string $name, array $headings, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $rows) {
            $file = fopen('php://output', 'w');

            if ($file === false) {
                return;
            }

            fwrite($file, "\u{FEFF}");
            fputcsv($file, $headings, escape: '');

            foreach ($rows as $row) {
                fputcsv($file, array_map(self::plain(...), $row), escape: '');
            }

            fclose($file);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A name starting with = or @ would run as a formula in Excel. */
    private static function plain(string $value): string
    {
        return preg_match('/^[=@\t\r+-](?!91 \d)/', $value) === 1 ? "'{$value}" : $value;
    }
}
