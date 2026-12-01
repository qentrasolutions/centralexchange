<?php

declare(strict_types=1);

namespace Cenx\Admin;

use Cenx\Http\Response;
use InvalidArgumentException;

/**
 * CSV für Import und Export (F-ADM-02). Export mit Semikolon und BOM, damit
 * Excel im deutschsprachigen Raum Umlaute und Spalten richtig erkennt; beim
 * Import werden Semikolon und Komma erkannt.
 */
final class Csv
{
    /**
     * @param list<string> $header
     * @param iterable<list<string|int|null>> $rows
     */
    public static function download(string $filename, array $header, iterable $rows): Response
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $header, ';', '"', '');
        foreach ($rows as $row) {
            // Formeln in Tabellenkalkulationen verhindern (CSV-Injection)
            $row = array_map(static fn ($v): string => preg_match(
                '/^[=+\-@\t\r]/',
                (string) $v,
            ) && !preg_match('/^\+?[0-9 ]+$/', (string) $v)
                ? "'" . $v
                : (string) $v, $row);
            fputcsv($handle, $row, ';', '"', '');
        }
        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return new Response($content, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * @return list<array<string, string>> Zeilen mit Spaltennamen aus der Kopfzeile (klein geschrieben)
     */
    public static function parse(string $content, int $maxRows = 5000): array
    {
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $lines = preg_split('/\r\n|\r|\n/', trim($content)) ?: [];
        if ($lines === [] || trim($lines[0]) === '') {
            throw new InvalidArgumentException(t('Die Datei ist leer.'));
        }
        $delimiter = substr_count($lines[0], ';') >= substr_count($lines[0], ',') ? ';' : ',';
        $header = array_map(
            static fn (string $h): string => strtolower(trim($h)),
            str_getcsv($lines[0], $delimiter, '"', ''),
        );
        $rows = [];
        foreach (array_slice($lines, 1) as $line) {
            if (trim($line) === '') {
                continue;
            }
            if (count($rows) >= $maxRows) {
                throw new InvalidArgumentException(t('Höchstens {max} Zeilen auf einmal.', ['max' => $maxRows]));
            }
            $values = str_getcsv($line, $delimiter, '"', '');
            $row = [];
            foreach ($header as $i => $name) {
                $row[$name] = trim((string) ($values[$i] ?? ''));
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
