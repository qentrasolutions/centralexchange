<?php

declare(strict_types=1);

namespace Cenx\Asterisk;

use InvalidArgumentException;

/**
 * Macht Werte aus der Datenbank sicher für Asterisk-Konfigurationsdateien.
 * Ein Zeilenumbruch in einem Namen könnte sonst beliebige Optionen einschleusen,
 * ein Semikolon den Rest der Zeile zum Kommentar machen.
 */
final class ConfigValue
{
    /** Freitext (Anzeigenamen): Steuerzeichen raus, Sonderzeichen entschärft. */
    public static function text(string $value): string
    {
        $value = (string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value);
        $value = str_replace(['\\', ';', '"', '<', '>', '[', ']'], ['', '\;', "'", '', '', '(', ')'], $value);

        return trim($value);
    }

    /** Bezeichner wie Sektionsnamen und Benutzernamen. */
    public static function identifier(string $value): string
    {
        if (!preg_match('/^[A-Za-z0-9_.+-]{1,64}$/', $value)) {
            throw new InvalidArgumentException(t('Ungültiger Bezeichner für Asterisk: {value}', ['value' => $value]));
        }

        return $value;
    }

    /** Rufnummern: Ziffern, optional mit führendem +. */
    public static function number(string $value): string
    {
        if (!preg_match('/^\+?[0-9]{1,32}$/', $value)) {
            throw new InvalidArgumentException(t('Ungültige Rufnummer: {value}', ['value' => $value]));
        }

        return $value;
    }

    /** Hostname oder IP-Adresse (IPv4/IPv6). */
    public static function host(string $value): string
    {
        $label = '[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?';
        $isHost = (bool) preg_match('/^(?=.{1,253}$)(' . $label . '\.)*' . $label . '$/', $value);
        if (!$isHost && filter_var($value, FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException(t('Ungültiger Host: {value}', ['value' => $value]));
        }

        return $value;
    }

    /** Passwörter: alles Druckbare außer Zeichen, die die Konfigurationssyntax brechen. */
    public static function secret(string $value): string
    {
        if ($value === '' || preg_match('/[\x00-\x1F\x7F;\s]/', $value)) {
            throw new InvalidArgumentException(t('Passwort enthält Zeichen, die Asterisk nicht verarbeiten kann.'));
        }

        return $value;
    }

    /** Codec-Liste wie "alaw,g722". */
    public static function codecs(string $value): string
    {
        $codecs = array_filter(array_map('trim', explode(',', strtolower($value))));
        foreach ($codecs as $codec) {
            if (!preg_match('/^[a-z0-9_]{2,16}$/', $codec)) {
                throw new InvalidArgumentException(t('Ungültiger Codec: {codec}', ['codec' => $codec]));
            }
        }

        return implode(',', $codecs);
    }
}
