<?php

namespace App\Modules\OrderTracking\Services;

use Illuminate\Http\Response;

class CsvDownload
{
    /** Header row from the JSON field names, then one line per row. */
    public static function make(string $filename, array $rows): Response
    {
        $handle = fopen('php://temp', 'r+');
        if ($rows !== []) {
            fputcsv($handle, array_keys(reset($rows)), escape: '');
        }
        foreach ($rows as $row) {
            fputcsv($handle, array_map(self::cell(...), array_values($row)), escape: '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename='.$filename,
        ]);
    }

    private static function cell(mixed $value): string
    {
        $text = match (true) {
            is_array($value) => implode('; ', $value),
            is_bool($value) => $value ? 'yes' : 'no',
            default => (string) $value,
        };

        // Stops spreadsheet apps from running the cell as a formula.
        return in_array(substr($text, 0, 1), ['=', '+', '-', '@'], true) ? "'".$text : $text;
    }
}
