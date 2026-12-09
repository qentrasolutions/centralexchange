<?php

declare(strict_types=1);

namespace Tx9\Telephony;

use Tx9\Asterisk\ConfigValue;
use InvalidArgumentException;
use PDO;

/**
 * Ziel eines Anrufs: Durchwahl, Überlauf einer Klingelgruppe oder Warteschlange,
 * Taste im Sprachmenü, Geschäftszeiten-Regel. Gespeichert als <feld>_type,
 * <feld>_id und <feld>_number (externe Rufnummer).
 */
final class Destination
{
    public const HANGUP = 'hangup';
    public const EXTENSION = 'extension';
    public const VOICEMAIL = 'voicemail';
    public const RING_GROUP = 'ring_group';
    public const QUEUE = 'queue';
    public const IVR = 'ivr';
    public const EXTERNAL = 'external';
    /** Ansage abspielen, dann auflegen (z. B. Öffnungszeiten) */
    public const PROMPT = 'prompt';
    public const CONFERENCE = 'conference';
    /** Faxbox: Fax empfangen, als PDF zustellen */
    public const FAX = 'fax';

    /** Typ => Tabelle für Typen, die auf einen Datensatz zeigen */
    public const TABLES = [
        self::EXTENSION => 'extensions',
        self::VOICEMAIL => 'extensions',
        self::RING_GROUP => 'ring_groups',
        self::QUEUE => 'queues',
        self::IVR => 'ivrs',
        self::PROMPT => 'prompts',
        self::CONFERENCE => 'conference_rooms',
        self::FAX => 'fax_boxes',
    ];

    public function __construct(
        public readonly string $type,
        public readonly ?int $id = null,
        public readonly ?string $number = null,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::HANGUP => t('Auflegen'),
            self::EXTENSION => t('Nebenstelle'),
            self::VOICEMAIL => t('Mailbox'),
            self::RING_GROUP => t('Klingelgruppe'),
            self::QUEUE => t('Warteschlange'),
            self::IVR => t('Sprachmenü'),
            self::EXTERNAL => t('Externe Rufnummer'),
            self::PROMPT => t('Ansage, dann auflegen'),
            self::CONFERENCE => t('Konferenzraum'),
            self::FAX => t('Faxbox'),
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row, string $prefix): self
    {
        $type = (string) ($row[$prefix . '_type'] ?? self::HANGUP);
        $id = $row[$prefix . '_id'] ?? null;
        $number = $row[$prefix . '_number'] ?? null;

        return new self(
            $type === '' ? self::HANGUP : $type,
            $id === null || $id === '' ? null : (int) $id,
            $number === null || $number === '' ? null : (string) $number,
        );
    }

    /**
     * Aus dem Formular: <feld> = "typ:id", <feld>_number = externe Nummer.
     */
    public static function fromInput(string $choice, string $number, PDO $pdo): self
    {
        [$type, $id] = array_pad(explode(':', $choice, 2), 2, '');
        if ($type === '' || $type === self::HANGUP) {
            return new self(self::HANGUP);
        }
        if ($type === self::EXTERNAL) {
            $number = (string) preg_replace('/[\s\/()-]/', '', $number);
            if ($number === '') {
                throw new InvalidArgumentException(t('Bitte die externe Rufnummer angeben.'));
            }
            if (!preg_match('/^\+?[0-9]{3,20}$/', $number)) {
                throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $number]));
            }

            return new self(self::EXTERNAL, null, $number);
        }
        $table = self::TABLES[$type] ?? null;
        if ($table === null || !ctype_digit($id)) {
            throw new InvalidArgumentException(t('Ungültiges Ziel.'));
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE id = ?");
        $stmt->execute([(int) $id]);
        if ((int) $stmt->fetchColumn() === 0) {
            throw new InvalidArgumentException(t('Das gewählte Ziel gibt es nicht mehr.'));
        }

        return new self($type, (int) $id);
    }

    public function choice(): string
    {
        return match ($this->type) {
            self::HANGUP => self::HANGUP . ':',
            self::EXTERNAL => self::EXTERNAL . ':',
            default => $this->type . ':' . (string) $this->id,
        };
    }

    /**
     * @return array<string, int|string|null>
     */
    public function toRow(string $prefix): array
    {
        return [
            $prefix . '_type' => $this->type,
            $prefix . '_id' => $this->id,
            $prefix . '_number' => $this->number,
        ];
    }

    /**
     * Wählplan-Zeilen (ohne "same => n,"). $exists prüft, ob der Datensatz
     * noch erzeugt wird; sonst wird aufgelegt statt in einen leeren Kontext gesprungen.
     *
     * @param array<int, array<string, mixed>> $extensionsById
     * @param callable(string, int): bool $exists
     * @return list<string>
     */
    public function dialplan(array $extensionsById, callable $exists): array
    {
        $ext = $this->id === null ? null : ($extensionsById[$this->id] ?? null);

        return match ($this->type) {
            self::EXTENSION => $ext === null
                ? ['NoOp(Ziel-Nebenstelle fehlt)', 'Hangup(1)']
                : ['Gosub(tx9-ext-' . ConfigValue::number((string) $ext['number']) . ',s,1)', 'Hangup()'],
            self::VOICEMAIL => $ext === null || !self::hasMailbox($ext)
                ? ['NoOp(Ziel-Mailbox fehlt)', 'Hangup(1)']
                : ['Answer()', 'VoiceMail(' . ConfigValue::number((string) $ext['number']) . '@default,u)', 'Hangup()'],
            self::RING_GROUP => $this->jump('tx9-rg-', $exists),
            self::QUEUE => $this->jump('tx9-queue-', $exists),
            self::IVR => $this->jump('tx9-ivr-', $exists),
            self::CONFERENCE => $this->jump('tx9-conf-', $exists),
            self::FAX => $this->jump('tx9-faxbox-', $exists),
            // Den Pfad zur Ansage kennt nur der Generator (FeatureGenerator::destination)
            self::PROMPT => ['NoOp(Ansage fehlt)', 'Hangup()'],
            // Weiterleitung nach außen mit fester Stufe Ausland, nie Mehrwertnummern (NF-SEC-05)
            self::EXTERNAL => $this->number === null ? ['Hangup(1)'] : [
                'Set(TX9_PERM=3)',
                'Goto(tx9-outbound,' . ConfigValue::number(ltrim($this->number, '+') === $this->number
                    ? $this->number
                    : '00' . ltrim($this->number, '+')) . ',1)',
            ],
            default => ['Hangup(21)'],
        };
    }

    /**
     * @param callable(string, int): bool $exists
     * @return list<string>
     */
    private function jump(string $context, callable $exists): array
    {
        if ($this->id === null || !$exists($this->type, $this->id)) {
            return ['NoOp(Ziel fehlt)', 'Hangup(1)'];
        }

        return ['Goto(' . $context . $this->id . ',s,1)'];
    }

    /**
     * @param array<string, mixed> $ext
     */
    public static function hasMailbox(array $ext): bool
    {
        return (int) ($ext['voicemail_enabled'] ?? 0) === 1
            && preg_match('/^[0-9]{4,12}$/', (string) ($ext['voicemail_pin'] ?? '')) === 1;
    }

    /**
     * Auswahlliste für Formulare: Gruppe => [Wert => Bezeichnung].
     *
     * @return array<string, array<string, string>>
     */
    public static function options(PDO $pdo, bool $withExternal = true): array
    {
        $labels = self::typeLabels();
        $options = [t('Allgemein') => [self::HANGUP . ':' => $labels[self::HANGUP]]];
        if ($withExternal) {
            $options[t('Allgemein')][self::EXTERNAL . ':'] = $labels[self::EXTERNAL];
        }
        $extensions = $pdo->query('SELECT id, number, display_name, voicemail_enabled FROM extensions ORDER BY number')
            ->fetchAll();
        foreach ($extensions as $row) {
            $label = $row['number'] . ' ' . $row['display_name'];
            $options[$labels[self::EXTENSION]][self::EXTENSION . ':' . $row['id']] = $label;
        }
        foreach ($extensions as $row) {
            if ((int) $row['voicemail_enabled'] === 1) {
                $label = $row['number'] . ' ' . $row['display_name'];
                $options[$labels[self::VOICEMAIL]][self::VOICEMAIL . ':' . $row['id']] = $label;
            }
        }
        $tables = [
            self::RING_GROUP => 'ring_groups',
            self::QUEUE => 'queues',
            self::IVR => 'ivrs',
            self::CONFERENCE => 'conference_rooms',
            self::FAX => 'fax_boxes',
        ];
        foreach ($tables as $type => $table) {
            foreach ($pdo->query("SELECT id, name, number FROM {$table} ORDER BY name")->fetchAll() as $row) {
                $options[$labels[$type]][$type . ':' . $row['id']] = trim(($row['number'] ?? '') . ' ' . $row['name']);
            }
        }
        foreach ($pdo->query("SELECT id, name FROM prompts WHERE kind = 'prompt' ORDER BY name")->fetchAll() as $row) {
            $options[$labels[self::PROMPT]][self::PROMPT . ':' . $row['id']] = (string) $row['name'];
        }

        return $options;
    }

    /**
     * Lesbare Beschreibung für Listen.
     */
    public static function describe(self $destination, PDO $pdo): string
    {
        $labels = self::typeLabels();
        if ($destination->type === self::EXTERNAL) {
            return $labels[self::EXTERNAL] . ' ' . (string) $destination->number;
        }
        $table = self::TABLES[$destination->type] ?? null;
        if ($table === null || $destination->id === null) {
            return $labels[$destination->type] ?? $destination->type;
        }
        $column = $table === 'extensions' ? "CONCAT(number, ' ', display_name)" : 'name';
        $stmt = $pdo->prepare("SELECT {$column} FROM {$table} WHERE id = ?");
        $stmt->execute([$destination->id]);
        $name = $stmt->fetchColumn();

        return $labels[$destination->type] . ' ' . ($name === false ? '?' : (string) $name);
    }

    /**
     * Wird ein Datensatz noch als Ziel benutzt? Für die Prüfung vor dem Löschen.
     *
     * @return list<string> Beschreibungen der Verwendungen
     */
    public static function usages(PDO $pdo, string $type, int $id): array
    {
        $types = $type === self::EXTENSION ? [self::EXTENSION, self::VOICEMAIL] : [$type];
        $in = implode(',', array_fill(0, count($types), '?'));
        $checks = [
            ['dids', 'destination', 'number', t('Eingehende Regel')],
            ['dids', 'closed', 'number', t('Eingehende Regel')],
            ['trunks', 'inbound', 'name', t('SIP-Trunk')],
            ['trunks', 'inbound_closed', 'name', t('SIP-Trunk')],
            ['ring_groups', 'fallback', 'name', t('Klingelgruppe')],
            ['queues', 'fallback', 'name', t('Warteschlange')],
            ['ivrs', 'timeout', 'name', t('Sprachmenü')],
            ['parking_lots', 'fallback', 'name', t('Parkplatz')],
        ];
        $found = [];
        foreach ($checks as [$table, $prefix, $label, $what]) {
            $stmt = $pdo->prepare(
                "SELECT {$label} FROM {$table} WHERE {$prefix}_type IN ({$in}) AND {$prefix}_id = ?",
            );
            $stmt->execute([...$types, $id]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $name) {
                $found[] = $what . ' ' . $name;
            }
        }
        $stmt = $pdo->prepare(
            "SELECT i.name, o.digit FROM ivr_options o JOIN ivrs i ON i.id = o.ivr_id"
            . " WHERE o.target_type IN ({$in}) AND o.target_id = ?",
        );
        $stmt->execute([...$types, $id]);
        foreach ($stmt->fetchAll() as $row) {
            $found[] = t('Sprachmenü') . ' ' . $row['name'] . ' (' . $row['digit'] . ')';
        }

        return array_values(array_unique($found));
    }
}
