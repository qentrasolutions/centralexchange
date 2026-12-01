<?php

declare(strict_types=1);

namespace Cenx\Telephony;

use Cenx\Admin\Csv;
use Cenx\Admin\Modules\BlockedNumbersModule;
use InvalidArgumentException;

/**
 * Liest Sperrlisten zum Import: CSV mit Kopfzeile (wie der Export:
 * number;direction;description, auch deutsch Rufnummer;Richtung;Grund) oder
 * einfacher Text mit einer Nummer pro Zeile, optional gefolgt von ; , oder
 * Tabulator und einem Grund. Zeilen mit # am Anfang sind Kommentare.
 */
final class BlocklistImport
{
    public const MAX_ROWS = 10000;

    private const NUMBER_COLUMNS = ['number', 'rufnummer', 'nummer', 'telefonnummer', 'phone', 'phone_number'];
    private const DIRECTION_COLUMNS = ['direction', 'richtung', 'sperren'];
    private const DESCRIPTION_COLUMNS = ['description', 'grund', 'beschreibung', 'reason', 'comment', 'kommentar'];

    /**
     * @return array{
     *     entries: array<string, array{number: string, direction: string, description: string}>,
     *     errors: list<string>
     * } Einträge nach Nummer (Doppelte in der Datei zählen einmal)
     * @throws InvalidArgumentException wenn die Datei leer oder zu groß ist
     */
    public static function parse(string $content, string $defaultDirection = 'both'): array
    {
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        if (trim($content) === '') {
            throw new InvalidArgumentException(t('Die Datei ist leer.'));
        }
        $defaultDirection = BlockedNumbersModule::direction($defaultDirection) ?? 'both';

        $lines = preg_split('/\r\n|\r|\n/', trim($content)) ?: [];
        $first = strtolower($lines[0]);
        $rows = [];
        if (self::isHeader($first)) {
            foreach (Csv::parse($content, self::MAX_ROWS) as $i => $row) {
                $rows[$i + 2] = [
                    self::pick($row, self::NUMBER_COLUMNS),
                    self::pick($row, self::DIRECTION_COLUMNS),
                    self::pick($row, self::DESCRIPTION_COLUMNS),
                ];
            }
        } else {
            foreach ($lines as $i => $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                if (count($rows) >= self::MAX_ROWS) {
                    throw new InvalidArgumentException(
                        t('Höchstens {max} Zeilen auf einmal.', ['max' => self::MAX_ROWS]),
                    );
                }
                $parts = preg_split('/\s*[;,\t]\s*/', $line, 3) ?: [$line];
                $direction = isset($parts[1]) && BlockedNumbersModule::direction($parts[1]) !== null ? $parts[1] : '';
                $description = $direction === ''
                    ? implode(', ', array_slice($parts, 1))
                    : (string) ($parts[2] ?? '');
                $rows[$i + 1] = [$parts[0], $direction, $description];
            }
        }

        $entries = [];
        $errors = [];
        foreach ($rows as $line => [$number, $direction, $description]) {
            if ($number === '') {
                $errors[] = t('Zeile {line}: {reason}', ['line' => $line, 'reason' => t('Keine Rufnummer.')]);
                continue;
            }
            try {
                $number = BlockedNumbersModule::normalizeNumber($number);
            } catch (InvalidArgumentException $e) {
                $errors[] = t('Zeile {line}: {reason}', ['line' => $line, 'reason' => $e->getMessage()]);
                continue;
            }
            $dir = $direction === '' ? $defaultDirection : BlockedNumbersModule::direction($direction);
            if ($dir === null) {
                $errors[] = t('Zeile {line}: {reason}', [
                    'line' => $line,
                    'reason' => t('Unbekannte Richtung: {value}', ['value' => $direction]),
                ]);
                continue;
            }
            $entries[$number] = [
                'number' => $number,
                'direction' => $number === 'anonymous' ? 'inbound' : $dir,
                'description' => mb_substr((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $description), 0, 128),
            ];
        }

        return ['entries' => $entries, 'errors' => $errors];
    }

    private static function isHeader(string $line): bool
    {
        $cells = array_map(
            static fn (string $c): string => trim($c, " \t\"'"),
            preg_split('/[;,]/', $line) ?: [],
        );

        return array_intersect($cells, self::NUMBER_COLUMNS) !== [];
    }

    /**
     * @param array<string, string> $row
     * @param list<string> $names
     */
    private static function pick(array $row, array $names): string
    {
        foreach ($names as $name) {
            if (isset($row[$name]) && $row[$name] !== '') {
                return $row[$name];
            }
        }

        return '';
    }
}
