<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

class Csv
{
    /**
     * Stream rows as a CSV download that opens correctly in Excel.
     *
     * @param  iterable<array>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 marker, so Excel shows ñ correctly
            fputcsv($out, $header, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map([self::class, 'cell'], $row), escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * Citizens control much of this text. A cell starting with = + - @ would
     * run as a formula when the file is opened in Excel, so it is quoted.
     */
    public static function cell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^\s*[=+\-@\t\r]/', $value) && ! is_numeric($value) ? "'" . $value : $value;
    }
}
