<?php

declare(strict_types=1);

namespace Cenx\Provisioning;

use Cenx\Admin\Modules\ContactsModule;
use PDO;

/**
 * Telefonbuch eines Kontos als vCards (Version 4.0) für Softphone-Apps:
 * alle Nebenstellen, das Firmentelefonbuch und die persönlichen Kontakte.
 * Nebenstellen bekommen zusätzlich eine SIP-Adresse (IMPP), damit Apps wie
 * Linphone sie direkt anrufen und Präsenz zuordnen können.
 */
final class AddressBook
{
    public const LIMIT = 5000;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array{uid: string, fields: array<string, list<string>>, vcard: string, etag: string}>
     */
    public function cards(?int $userId, string $sipDomain): array
    {
        $cards = [];
        $extensions = $this->pdo->query(
            'SELECT e.id, e.number, e.display_name, u.department, u.email AS user_email, e.email'
            . ' FROM extensions e LEFT JOIN users u ON u.id = e.user_id'
            . ' WHERE e.enabled = 1 ORDER BY e.number',
        );
        foreach ($extensions as $e) {
            $name = trim((string) $e['display_name']) !== '' ? (string) $e['display_name'] : (string) $e['number'];
            $cards[] = self::card('ext-' . (int) $e['id'], [
                'FN' => [$name],
                'N' => [self::structuredName($name)],
                'ORG' => array_filter([(string) ($e['department'] ?? '')]),
                'TEL' => ['work:' . $e['number']],
                'IMPP' => ['sip:' . $e['number'] . '@' . $sipDomain],
                'EMAIL' => array_filter([(string) ($e['email'] ?: ($e['user_email'] ?? ''))]),
            ]);
        }

        $stmt = $this->pdo->prepare(
            'SELECT * FROM contacts WHERE owner_user_id IS NULL OR owner_user_id = ?'
            . ' ORDER BY last_name, first_name, id LIMIT ' . self::LIMIT,
        );
        $stmt->execute([$userId ?? 0]);
        foreach ($stmt->fetchAll() as $c) {
            $tels = [];
            $types = ['phone_business' => 'work', 'phone_mobile' => 'cell', 'phone_other' => 'voice'];
            foreach ($types as $col => $type) {
                if (trim((string) $c[$col]) !== '') {
                    $tels[] = $type . ':' . trim((string) $c[$col]);
                }
            }
            if ($tels === []) {
                continue;
            }
            $name = ContactsModule::displayName($c);
            $org = trim(implode(';', array_filter([(string) $c['company'], (string) $c['department']])));
            $cards[] = self::card('contact-' . (int) $c['id'], [
                'FN' => [$name],
                'N' => [$c['first_name'] === '' && $c['last_name'] === ''
                    ? self::structuredName($name)
                    : self::escape((string) $c['last_name']) . ';' . self::escape((string) $c['first_name']) . ';;;'],
                'ORG' => array_filter([$org]),
                'TEL' => $tels,
                'EMAIL' => array_filter([(string) $c['email']]),
                'CATEGORIES' => [$c['owner_user_id'] === null ? 'Firma' : 'Persönlich'],
            ]);
        }

        return $cards;
    }

    /**
     * Prüfsumme über alle Karten: ändert sich, sobald sich eine Karte ändert.
     *
     * @param list<array{etag: string}> $cards
     */
    public static function ctag(array $cards): string
    {
        return substr(hash('sha256', implode(',', array_column($cards, 'etag'))), 0, 32);
    }

    /**
     * @param array<string, list<string>> $fields Werte; TEL als "typ:nummer", N schon strukturiert
     * @return array{uid: string, fields: array<string, list<string>>, vcard: string, etag: string}
     */
    private static function card(string $uid, array $fields): array
    {
        $lines = ['BEGIN:VCARD', 'VERSION:4.0', 'UID:urn:cenx:' . $uid];
        $plain = [];
        foreach ($fields as $name => $values) {
            foreach ($values as $value) {
                $value = (string) $value;
                if ($name === 'TEL') {
                    [$type, $number] = explode(':', $value, 2);
                    // Als Text statt tel:-URI: so zeigen und wählen auch ältere Apps die Nummer direkt
                    $lines[] = 'TEL;TYPE=' . $type . ':' . self::escape($number);
                    $plain['TEL'][] = $number;
                    continue;
                }
                if ($name === 'N' || $name === 'IMPP') {
                    $lines[] = $name . ':' . $value; // schon strukturiert bzw. URI
                } elseif ($name === 'ORG') {
                    $lines[] = 'ORG:' . implode(';', array_map(self::escape(...), explode(';', $value)));
                } else {
                    $lines[] = $name . ':' . self::escape($value);
                }
                $plain[$name][] = $value;
            }
        }
        $lines[] = 'END:VCARD';
        $vcard = implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";

        return ['uid' => $uid, 'fields' => $plain, 'vcard' => $vcard, 'etag' => '"' . md5($vcard) . '"'];
    }

    private static function structuredName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        if (count($parts) < 2) {
            return self::escape($name) . ';;;;';
        }
        $last = array_pop($parts);

        return self::escape($last) . ';' . self::escape(implode(' ', $parts)) . ';;;';
    }

    /** Sonderzeichen in vCard-Werten (RFC 6350, 3.4) */
    private static function escape(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return str_replace(['\\', ',', ';', "\n"], ['\\\\', '\\,', '\\;', '\\n'], $value);
    }

    /** Zeilen über 75 Byte falten, ohne UTF-8-Zeichen zu zerteilen (RFC 6350, 3.2) */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > ($out === '' ? 75 : 74)) {
                $out .= ($out === '' ? '' : "\r\n ") . $current;
                $current = '';
            }
            $current .= $char;
        }

        return $out . "\r\n " . $current;
    }
}
