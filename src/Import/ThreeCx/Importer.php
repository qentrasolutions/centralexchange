<?php

declare(strict_types=1);

namespace Tx9\Import\ThreeCx;

use Tx9\Asterisk\ConfigValue;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\AudioFile;
use Tx9\Telephony\BusinessHours;
use Tx9\Telephony\Destination;
use Tx9\Telephony\ExtensionNumber;
use Tx9\Telephony\ExtensionService;
use Tx9\Telephony\InternalNumbers;
use Tx9\Telephony\SecretGenerator;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Übernimmt einen 3CX-Schnappschuss (BackupReader) in TX9.
 *
 * plan() zeigt, was übernommen werden kann, was es schon gibt und was nicht
 * geht, jeweils mit Hinweisen, was dabei verloren geht. apply() legt die
 * ausgewählten Einträge an. Es wird nur ergänzt, nie geändert oder gelöscht;
 * vorhandene Nebenstellen, Trunks usw. mit gleicher Nummer bleiben, wie sie sind.
 *
 * Zugangsdaten der Nebenstellen werden neu erzeugt (NF-SEC-02); Telefone
 * holen sie sich über die Provisionierung. Übernommen werden die Zugangsdaten
 * der SIP-Trunks und die Mailbox-PINs, die die Benutzer kennen.
 */
final class Importer
{
    public const NEW = 'new';
    public const EXISTS = 'exists';
    public const UNSUPPORTED = 'unsupported';

    /** Kategorie => Überschrift, in der Reihenfolge der Übernahme */
    public const CATEGORIES = [
        'extensions' => 'Nebenstellen',
        'groups' => 'Gruppen',
        'ring_groups' => 'Klingelgruppen',
        'queues' => 'Warteschlangen',
        'ivrs' => 'Sprachmenüs',
        'prompts' => 'Ansagen',
        'trunks' => 'SIP-Trunks',
        'inbound' => 'Eingehende Regeln',
        'outbound' => 'Ausgehende Regeln',
        'phones' => 'Telefone',
        'contacts' => 'Kontakte',
    ];

    public const SCHEDULE_NAME = '3CX Geschäftszeiten (bitte prüfen)';

    /** Name bis Dezember 2026, damit ein erneuter Import keine zweiten Geschäftszeiten anlegt */
    private const OLD_SCHEDULE_NAME = '3CX Bürozeiten (bitte prüfen)';

    private const CODECS = [
        'PCMA' => 'alaw', 'PCMU' => 'ulaw', 'G722' => 'g722', 'OPUS' => 'opus', 'G729' => 'g729', 'GSM' => 'gsm',
    ];

    private const QUEUE_STRATEGIES = [
        'RingAll' => 'ringall', 'Hunt' => 'linear', 'HuntRandomStart' => 'random', 'NextAgent' => 'rrmemory',
        'LongestWaiting' => 'leastrecent', 'LeastTalkTime' => 'fewestcalls', 'FewestAnswered' => 'fewestcalls',
        'HuntBy3s' => 'linear', 'First' => 'linear', 'HuntBy2s' => 'linear',
    ];

    /** @var array<string, array{0: string, 1: int}> 3CX-Nummer eines Sprachmenüs => [Typ, ID] */
    private array $ivrTargets = [];

    /** Landesvorwahl der Sicherung */
    private string $snapshotCountry = '43';

    /** @var list<string> Hinweise beim Übernehmen */
    private array $applyNotes = [];

    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly AudioFile $audio = new AudioFile(),
    ) {
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return array{
     *     settings: array<string, array{from: string, to: string}>,
     *     categories: array<string, list<array<string, mixed>>>,
     *     report: list<array{area: string, text: string}>,
     *     feature_codes: array<string, string>
     * }
     */
    public function plan(array $snapshot): array
    {
        $this->snapshotCountry = (string) ($snapshot['country_code'] ?? '43');
        $settings = [];
        $length = $this->extensionLength($snapshot, $settings);
        $categories = [
            'extensions' => $this->planExtensions($snapshot, $length),
            'groups' => $this->planGroups($snapshot),
            'ring_groups' => $this->planRingGroups($snapshot),
            'queues' => $this->planQueues($snapshot),
            'ivrs' => $this->planIvrs($snapshot),
            'prompts' => $this->planGreetings($snapshot),
            'trunks' => $this->planTrunks($snapshot),
            'inbound' => $this->planInbound($snapshot),
            'outbound' => $this->planOutbound($snapshot),
            'phones' => $this->planPhones($snapshot),
            'contacts' => $this->planContacts($snapshot),
        ];

        return [
            'settings' => $settings,
            'categories' => $categories,
            'report' => $this->report($snapshot),
            'feature_codes' => (array) ($snapshot['feature_codes'] ?? []),
        ];
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param list<string> $selected Schlüssel der ausgewählten Einträge
     * @return array{
     *     created: list<array{category: string, label: string}>,
     *     failed: list<array{label: string, reason: string}>,
     *     notes: list<string>
     * }
     */
    public function apply(array $snapshot, array $selected, string $audioDir): array
    {
        $plan = $this->plan($snapshot);
        $selected = array_flip($selected);
        $created = [];
        $failed = [];
        $this->applyNotes = [];
        $this->ivrTargets = [];

        $wanted = static function (array $item) use ($selected): bool {
            return $item['status'] === self::NEW && isset($selected[$item['key']]);
        };
        $anyExtension = array_filter($plan['categories']['extensions'], $wanted) !== [];
        if ($anyExtension && isset($plan['settings']['extension_length'])) {
            $this->settings->set('extension_length', $plan['settings']['extension_length']['to']);
        }

        // Sprachmenüs in zwei Durchgängen: erst anlegen, dann Tasten verknüpfen (Ziele können andere Menüs sein)
        $ivrOptions = [];
        foreach (self::CATEGORIES as $category => $_) {
            foreach ($plan['categories'][$category] as $item) {
                if (!$wanted($item)) {
                    continue;
                }
                try {
                    $this->pdo->beginTransaction();
                    $label = $this->create($category, $item, $audioDir);
                    $this->pdo->commit();
                    if ($category === 'ivrs' && $item['data']['options'] !== []) {
                        $ivrOptions[] = $item;
                    }
                    $created[] = ['category' => $category, 'label' => $label];
                } catch (Throwable $e) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    $failed[] = [
                        'label' => $item['label'],
                        'reason' => $e instanceof InvalidArgumentException ? $e->getMessage() : t('Interner Fehler. '
                            . 'Details stehen im Server-Log.'),
                    ];
                    if (!$e instanceof InvalidArgumentException) {
                        error_log('3CX-Import: ' . $e->getMessage());
                    }
                }
            }
        }
        foreach ($ivrOptions as $item) {
            $this->linkIvr($item);
        }

        return ['created' => $created, 'failed' => $failed, 'notes' => array_values(array_unique($this->applyNotes))];
    }

    // ---------------------------------------------------------------- Planung

    /**
     * 3CX nutzt meist 4-stellige Nebenstellen. Ist TX9 noch leer, wird die
     * Länge der Kurzwahl angepasst; sonst passen nur gleich lange Nummern.
     *
     * @param array<string, mixed> $snapshot
     * @param array<string, array{from: string, to: string}> $settings
     */
    private function extensionLength(array $snapshot, array &$settings): int
    {
        $current = (int) $this->settings->get('extension_length', '3');
        $lengths = [];
        foreach ($snapshot['extensions'] as $ext) {
            if (preg_match('/^[1-9][0-9]{1,5}$/', (string) $ext['number']) === 1) {
                $lengths[strlen((string) $ext['number'])] = true;
            }
        }
        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM extensions')->fetchColumn();
        if ($count === 0 && count($lengths) === 1) {
            $length = (int) array_key_first($lengths);
            if ($length !== $current) {
                $settings['extension_length'] = ['from' => (string) $current, 'to' => (string) $length];
            }

            return $length;
        }

        return $current;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private function planExtensions(array $snapshot, int $length): array
    {
        $items = [];
        foreach ($snapshot['extensions'] as $ext) {
            $number = (string) $ext['number'];
            $name = self::displayName($ext);
            $notes = [];
            $status = self::NEW;
            try {
                ExtensionNumber::validate($number, $length);
                if ($this->numberTaken($number)) {
                    $status = self::EXISTS;
                }
            } catch (InvalidArgumentException $e) {
                $status = self::UNSUPPORTED;
                $notes[] = $e->getMessage();
            }
            if ($status === self::NEW) {
                $notes[] = t('Neue SIP-Zugangsdaten; Telefone über die Provisionierung neu einrichten.');
                if ($ext['voicemail'] && !self::validPin((string) $ext['voicemail_pin'])) {
                    $notes[] = t('Mailbox-PIN wird neu erzeugt.');
                }
                foreach ($ext['forwards'] as $kind => $dest) {
                    $kept = ['VoiceMail', 'None', 'Extension', 'External', 'ExternalNumber'];
                    if (!in_array($dest['to'], $kept, true)) {
                        $notes[] = t('Umleitung ({kind}) an {target} wird nicht übernommen.', [
                            'kind' => self::forwardLabel($kind),
                            'target' => self::describe($dest),
                        ]);
                    }
                }
                if ((int) $ext['custom_profiles'] > 0) {
                    $notes[] = t('Statusprofile (Abwesend, Urlaub …) gibt es in TX9 nicht; nur „Verfügbar“ wird '
                        . 'übernommen.');
                }
                if ((string) $ext['mobile'] !== '') {
                    $notes[] = t('Handynummer: in TX9 über Follow Me eintragen.');
                }
            }
            $items[] = self::item('extension:' . $number, $number . ' ' . $name, $status, $notes, $ext, [
                t('E-Mail') => (string) $ext['email'] !== '' ? t('ja') : t('nein'),
                t('Mailbox') => $ext['voicemail'] ? t('ja') : t('nein'),
                t('Telefone') => (string) count($ext['phones']),
            ]);
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private function planGroups(array $snapshot): array
    {
        $items = [];
        foreach ($snapshot['groups'] as $group) {
            $name = self::groupName((string) $group['name']);
            $status = $this->exists('extension_groups', 'name', $name) ? self::EXISTS : self::NEW;
            $notes = $status === self::NEW
                ? [t('Rollen und Rechte der 3CX-Gruppe (Manager, Präsenz sehen …) werden nicht übernommen.')]
                : [];
            $items[] = self::item('group:' . $name, $name, $status, $notes, $group + ['tx9_name' => $name], [
                t('Mitglieder') => (string) count($group['members']),
            ]);
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private function planRingGroups(array $snapshot): array
    {
        $items = [];
        foreach ($snapshot['ring_groups'] as $rg) {
            $number = (string) $rg['number'];
            $notes = [];
            $paging = $rg['strategy'] === 'Paging';
            $status = $this->numberStatus($number, $notes);
            if ($status === self::NEW) {
                if ($paging) {
                    $notes[] = t('Wird als Durchsage-Gruppe angelegt (3CX-Strategie „Paging“).');
                } elseif (!in_array($rg['strategy'], ['Hunt', 'Prioritized', 'RingAll'], true)) {
                    $notes[] = t('Strategie „{strategy}“ wird zu „alle '
                        . 'gleichzeitig“.', ['strategy' => $rg['strategy']]);
                }
                if (!$paging && $rg['fallback']['to'] !== 'None') {
                    $notes[] = t('Ziel ohne Annahme: {target}', ['target' => self::describe($rg['fallback'])]);
                }
            }
            $items[] = self::item(
                'ring_group:' . $number,
                $number . ' ' . $rg['name'],
                $status,
                $notes,
                $rg,
                [t('Mitglieder') => implode(', ', $rg['members'])],
            );
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private function planQueues(array $snapshot): array
    {
        $items = [];
        foreach ($snapshot['queues'] as $queue) {
            $number = (string) $queue['number'];
            $notes = [];
            $status = $this->numberStatus($number, $notes);
            if ($status === self::NEW) {
                $notes[] = t('Ansagen, Rückruf und SLA-Einstellungen der 3CX-Warteschlange bitte in TX9 prüfen.');
            }
            $items[] = self::item(
                'queue:' . $number,
                $number . ' ' . $queue['name'],
                $status,
                $notes,
                $queue,
                [t('Mitglieder') => implode(', ', $queue['members'])],
            );
        }

        return $items;
    }

    /**
     * Sprachmenüs ohne Tasten (z. B. das 3CX-Feiertagsmenü) sind in TX9 eine
     * Ansage mit anschließendem Auflegen.
     *
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private function planIvrs(array $snapshot): array
    {
        $items = [];
        foreach ($snapshot['ivrs'] as $ivr) {
            $number = (string) $ivr['number'];
            $notes = [];
            $status = self::NEW;
            $asPrompt = $ivr['options'] === [];
            if ($ivr['system']) {
                $status = self::UNSUPPORTED;
                $notes[] = t('Internes 3CX-Menü (PIN-Schutz bzw. Rückruf aus der Warteschlange), in TX9 nicht nötig.');
            } elseif ($asPrompt && $ivr['prompt_file'] === null) {
                $status = self::UNSUPPORTED;
                $notes[] = t('Menü ohne Tasten und ohne Ansage.');
            } elseif ($asPrompt) {
                if ($this->exists('prompts', 'name', self::promptName($ivr))) {
                    $status = self::EXISTS;
                } else {
                    $notes[] = t('Menü ohne Tasten: wird zur Ansage „{name}“ (abspielen, dann auflegen).', [
                        'name' => self::promptName($ivr),
                    ]);
                }
            } else {
                if ($this->exists('ivrs', 'name', (string) $ivr['name'])) {
                    $status = self::EXISTS;
                } elseif (preg_match('/^[1-9][0-9]{1,5}$/', $number) === 1 && $this->numberTaken($number)) {
                    $status = self::EXISTS;
                }
                if (preg_match('/^[1-9][0-9]{1,5}$/', $number) !== 1) {
                    $notes[] = t('Nummer „{number}“ passt nicht zu TX9; das Menü bekommt keine interne Nummer.', [
                        'number' => $number,
                    ]);
                }
                if ($ivr['prompt_file'] === null && $ivr['prompt'] !== '') {
                    $notes[] = t('Ansage „{file}“ fehlt im Archiv.', ['file' => $ivr['prompt']]);
                }
            }
            $items[] = self::item('ivr:' . $number, $number . ' ' . $ivr['name'], $status, $notes, $ivr, [
                t('Tasten') => (string) count($ivr['options']),
                t('Ansage') => $ivr['prompt_file'] !== null ? t('ja') : t('nein'),
            ]);
        }

        return $items;
    }

    /**
     * Persönliche Mailbox-Begrüßungen landen in der Ansagen-Bibliothek.
     *
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private function planGreetings(array $snapshot): array
    {
        $items = [];
        foreach ($snapshot['extensions'] as $ext) {
            if ($ext['greeting'] === null) {
                continue;
            }
            $name = t('Mailbox-Begrüßung {number} (3CX)', ['number' => $ext['number']]);
            $status = $this->exists('prompts', 'name', $name) ? self::EXISTS : self::NEW;
            $notes = $status === self::NEW
                ? [t('Kommt in die Ansagen-Bibliothek; die Mailbox selbst spielt weiter die Standardansage.')]
                : [];
            $items[] = self::item('greeting:' . $ext['number'], $name, $status, $notes, [
                'name' => $name,
                'file' => $ext['greeting'],
            ], []);
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private function planTrunks(array $snapshot): array
    {
        $items = [];
        foreach ($snapshot['trunks'] as $trunk) {
            $notes = [];
            $status = $this->exists('trunks', 'name', (string) $trunk['name']) ? self::EXISTS : self::NEW;
            if ($trunk['type'] !== 'provider') {
                $status = self::UNSUPPORTED;
                $notes[] = t('VoIP-Gateway (ISDN/analog) wird nicht übernommen; bitte als SIP-Trunk mit '
                    . 'IP-Anmeldung anlegen.');
            } else {
                try {
                    ConfigValue::host((string) $trunk['host']);
                } catch (InvalidArgumentException $e) {
                    $status = self::UNSUPPORTED;
                    $notes[] = $e->getMessage();
                }
            }
            if ($status === self::NEW) {
                $notes[] = t('Zugangsdaten werden übernommen. Rufnummernformat und Transport (UDP) beim Anbieter '
                    . 'prüfen.');
                if (array_filter($trunk['dids'], static fn (string $d): bool => !self::isPlainNumber($d)) !== []) {
                    $notes[] = t('Rufnummern mit Platzhaltern (*) werden nicht übernommen; dafür Durchwahlblöcke '
                        . 'nutzen.');
                }
            }
            $items[] = self::item('trunk:' . $trunk['name'], (string) $trunk['name'], $status, $notes, $trunk, [
                t('Anbieter') => self::provider((string) $trunk['template']),
                t('Rufnummern') => (string) count($trunk['dids']),
                t('Gleichzeitige Gespräche') => (string) $trunk['channels'],
            ]);
        }

        return $items;
    }

    /**
     * Regeln „Basierend auf DID“ ergeben eine Rufnummer, „Alle Anrufe“ gilt
     * für alle Rufnummern der Leitung ohne eigene Regel.
     *
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private function planInbound(array $snapshot): array
    {
        $cc = (string) $snapshot['country_code'];
        $trunks = [];
        foreach ($snapshot['trunks'] as $trunk) {
            $trunks[$trunk['name']] = $trunk;
        }
        $covered = [];
        foreach ($snapshot['inbound'] as $rule) {
            if ($rule['condition'] === 'BasedOnDID' && self::isPlainNumber((string) $rule['did'])) {
                $covered[self::e164((string) $rule['did'], $cc)] = true;
            }
        }
        $items = [];
        foreach ($snapshot['inbound'] as $rule) {
            $trunk = $trunks[$rule['trunk']] ?? null;
            if ($trunk === null) {
                continue; // Webmeeting-Brücke o. Ä.
            }
            $numbers = [];
            if ($rule['condition'] === 'BasedOnDID') {
                $numbers = [(string) $rule['did']];
            } elseif ($rule['condition'] === 'ForwardAll') {
                $numbers = array_merge($trunk['dids'], [(string) $trunk['main_number']]);
            }
            $numbers = array_values(array_unique(array_map(
                static fn (string $n): string => self::e164($n, $cc),
                array_filter($numbers, static fn (string $n): bool => self::isPlainNumber($n)),
            )));
            if ($rule['condition'] === 'ForwardAll') {
                $numbers = array_values(array_filter($numbers, static fn (string $n): bool => !isset($covered[$n])));
            }
            foreach ($numbers as $number) {
                $covered[$number] = true;
                $notes = [];
                $status = $this->exists('dids', 'number', $number) ? self::EXISTS : self::NEW;
                if (!in_array($rule['condition'], ['BasedOnDID', 'ForwardAll'], true)) {
                    $status = self::UNSUPPORTED;
                    $notes[] = t('Regel nach Anrufer-Nummer gibt es in TX9 nicht.');
                }
                $closed = $rule['use_closed'] && !self::sameDestination($rule['office'], $rule['closed']);
                if ($status === self::NEW) {
                    if ($rule['call_type'] !== 'AllCalls') {
                        $notes[] = t('Bedingung „{type}“ wird nicht übernommen; die Regel gilt für alle Anrufe.', [
                            'type' => $rule['call_type'],
                        ]);
                    }
                    if ($closed) {
                        $notes[] = t('Außerhalb der Geschäftszeiten: {target}. Geschäftszeiten „{schedule}“ '
                            . '(Mo–Fr 8–17 Uhr, Feiertage) bitte anpassen.', [
                            'target' => self::describe($rule['closed']),
                            'schedule' => self::SCHEDULE_NAME,
                        ]);
                    }
                    $holidayTarget = $rule['holiday']['to'] === 'None' ? null : $rule['holiday'];
                    $otherwise = $closed ? $rule['closed'] : $rule['office'];
                    if ($holidayTarget !== null && !self::sameDestination($holidayTarget, $otherwise)) {
                        $notes[] = t('Eigenes Feiertagsziel ({target}) gibt es in TX9 nicht; an Feiertagen gilt '
                            . 'das Ziel außerhalb der Geschäftszeiten.', [
                            'target' => self::describe($holidayTarget),
                        ]);
                    }
                }
                $items[] = self::item('inbound:' . $number, $number, $status, $notes, $rule + [
                    'number' => $number,
                    'with_schedule' => $closed,
                ], [
                    t('Trunk') => (string) $rule['trunk'],
                    t('Ziel') => self::describe($rule['office']),
                ]);
            }
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private function planOutbound(array $snapshot): array
    {
        $prefix = (string) ($this->settings->get('outbound_prefix', '0') ?: '0');
        $items = [];
        foreach ($snapshot['outbound'] as $rule) {
            $notes = [];
            $status = $this->exists('outbound_rules', 'name', (string) $rule['name']) ? self::EXISTS : self::NEW;
            $digits = array_values(array_filter($rule['prefixes'], static fn (string $p): bool => ctype_digit($p)));
            $emergency = $digits !== [] && array_diff($digits, ExtensionNumber::EMERGENCY_NUMBERS) === [];
            if ($emergency) {
                $status = self::UNSUPPORTED;
                $notes[] = t('Notrufe wählt TX9 immer selbst über den Notruf-Trunk.');
            } elseif ($rule['prefixes'] !== [] && $digits === []) {
                $status = self::UNSUPPORTED;
                $notes[] = t('Präfix „{prefix}“ ist keine Ziffernfolge; Nummern mit + wandelt TX9 selbst um.', [
                    'prefix' => implode(',', $rule['prefixes']),
                ]);
            } elseif ($rule['routes'] === []) {
                $status = self::UNSUPPORTED;
                $notes[] = t('Regel ohne Trunk.');
            }
            if ($status === self::NEW) {
                $notes[] = t('In TX9 wird mit Amtsholung {prefix} gewählt; die Regel prüft die Nummer danach.', [
                    'prefix' => $prefix,
                ]);
                if (count($digits) < count($rule['prefixes'])) {
                    $notes[] = t('Präfixe mit anderen Zeichen als Ziffern entfallen.');
                }
                $first = $rule['routes'][0];
                foreach (array_slice($rule['routes'], 1) as $route) {
                    if ($route['strip'] !== $first['strip'] || $route['prepend'] !== $first['prepend']) {
                        $notes[] = t('Ersatz-Trunks wählen mit derselben Umschreibung wie der erste Trunk.');
                        break;
                    }
                }
                if (count($rule['routes']) > 3) {
                    $notes[] = t('Mehr als drei Trunks: nur die ersten drei werden übernommen.');
                }
                if ($rule['restricted']) {
                    $notes[] = t('Die Einschränkung auf bestimmte Nebenstellen oder Gruppen entfällt; die Regel '
                        . 'gilt für alle.');
                }
            }
            $items[] = self::item('outbound:' . $rule['name'], (string) $rule['name'], $status, $notes, $rule, [
                t('Präfixe') => $digits === [] ? t('alle Nummern') : implode(', ', $digits),
                t('Trunks') => implode(', ', array_map(static fn (array $r): string => $r['gateway'], $rule['routes'])),
            ]);
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private function planPhones(array $snapshot): array
    {
        $items = [];
        foreach ($snapshot['extensions'] as $ext) {
            foreach ($ext['phones'] as $phone) {
                $mac = (string) $phone['mac'];
                $vendor = self::vendor((string) $phone['template'] . ' ' . (string) $phone['model']);
                $notes = [];
                $status = self::NEW;
                if (strlen($mac) !== 12) {
                    $status = self::UNSUPPORTED;
                    $notes[] = t('Ungültige MAC-Adresse.');
                } elseif ($this->exists('phones', 'mac', $mac)) {
                    $status = self::EXISTS;
                } elseif ($vendor === null) {
                    // Andere Marke: als generisches Telefon übernehmen, Zugangsdaten unter „Einrichtung“
                    $vendor = 'generic';
                    $notes[] = t('TX9 provisioniert Yealink, Snom und Grandstream; dieses Telefon bitte von Hand '
                        . 'einrichten.');
                    $notes[] = t('Wird als generisches Telefon angelegt. Server und Zugangsdaten stehen unter '
                        . 'Telefone > Einrichtung.');
                } else {
                    $notes[] = t('Funktionstasten (BLF) und Einstellungen aus 3CX werden nicht übernommen.');
                    $notes[] = t('Telefon auf die Provisionierungsadresse von TX9 umstellen (Werkseinstellungen '
                        . 'oder Hersteller-Dienst).');
                }
                $items[] = self::item(
                    'phone:' . $mac,
                    trim((string) $phone['model']) . ' · ' . $ext['number'],
                    $status,
                    $notes,
                    $phone + ['vendor' => $vendor, 'extension' => $ext['number']],
                    [t('MAC') => self::formatMac($mac)],
                );
            }
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private function planContacts(array $snapshot): array
    {
        $items = [];
        foreach ($snapshot['contacts'] as $i => $contact) {
            $label = trim($contact['first_name'] . ' ' . $contact['last_name']) ?: $contact['company'];
            $items[] = self::item('contact:' . $i, $label, self::NEW, [], $contact, []);
        }

        return $items;
    }

    /**
     * Was es in TX9 nicht gibt oder was absichtlich nicht übernommen wird.
     *
     * @param array<string, mixed> $snapshot
     * @return list<array{area: string, text: string}>
     */
    private function report(array $snapshot): array
    {
        $info = $snapshot['info'];
        $r = [];
        $add = static function (string $area, string $text) use (&$r): void {
            $r[] = ['area' => $area, 'text' => $text];
        };
        if ((int) $info['calls'] > 0) {
            $add(t('Anrufliste'), t('{count} Gespräche aus der 3CX-Anrufliste bleiben in 3CX (anderes Format, '
                . 'Personendaten).', [
                'count' => $info['calls'],
            ]));
        }
        if ((int) $info['chat_messages'] > 0 || (int) $info['chat_files'] > 0) {
            $add(t('Chat'), t('{count} Chatnachrichten und Dateien werden nicht übernommen.', [
                'count' => (int) $info['chat_messages'] + (int) $info['chat_files'],
            ]));
        }
        if ((int) $info['recordings'] > 0) {
            $add(t('Aufzeichnungen'), t('{count} Aufzeichnungen sind nicht in der Sicherung enthalten bzw. werden '
                . 'nicht übernommen.', [
                'count' => $info['recordings'],
            ]));
        }
        $add(t('Lizenz und Domain'), t('3CX-Lizenz, 3CX-FQDN und Zertifikate gelten nur für 3CX. Zertifikat in '
            . 'TX9 unter Einstellungen > Zertifikat.'));
        if ($info['mail_server']) {
            $add(t('E-Mail'), t('Der SMTP-Server aus 3CX wird nicht übernommen; unter Einstellungen > E-Mail '
                . 'eintragen.'));
        }
        if ((int) $info['denied_ips'] > 0) {
            $add(t('Sperrliste'), t('{count} gesperrte IP-Adressen der 3CX-Einbruchserkennung werden nicht '
                . 'übernommen; TX9 sperrt selbst (fail2ban).', [
                'count' => $info['denied_ips'],
            ]));
        }
        if ((int) $info['parking_slots'] > 0) {
            $add(t('Parken'), t('Gemeinsame 3CX-Parkplätze (SP0 …): in TX9 unter Parken einen Parkplatz anlegen.'));
        }
        if ((string) $info['conference_number'] !== '') {
            $add(t('Konferenzen'), t('Konferenz-Einwahl {number}: in TX9 Konferenzräume mit PIN anlegen.', [
                'number' => $info['conference_number'],
            ]));
        }
        if ((string) $info['fax_number'] !== '') {
            $add(t('Fax'), t('Fax-Nebenstelle {number} (Fax an E-Mail) gibt es in TX9 '
                . 'nicht.', ['number' => $info['fax_number']]));
        }
        if (!$info['office_hours']) {
            $add(t('Geschäftszeiten'), t('Die Sicherung enthält keine Geschäftszeiten. Regeln mit eigenem Ziel '
                . 'außerhalb der Geschäftszeiten bekommen die Geschäftszeiten „{name}“.', [
                'name' => self::SCHEDULE_NAME,
            ]));
        }
        if ((int) $info['holidays'] > 0) {
            $add(t('Feiertage'), t('{count} eigene Feiertage aus 3CX bitte unter Geschäftszeiten > Feiertage und '
                . 'Schließtage eintragen (österreichische Feiertage kennt TX9).', [
                'count' => $info['holidays'],
            ]));
        }
        if ((int) $info['blf_phones'] > 0) {
            $add(t('Telefone'), t('Provisionierungsdateien, Funktionstasten und Firmware-Einstellungen aus 3CX '
                . 'werden nicht übernommen.'));
        }
        if ((int) $info['phonebook_entries'] === 0) {
            $add(t('Kontakte'), t('Die Sicherung enthält kein Firmentelefonbuch. Kontakte aus 3CX als CSV '
                . 'exportieren und unter Kontakte importieren.'));
        }
        $add(t('Benutzerkonten'), t('3CX-Benutzer werden Nebenstellen. Zugänge für Webclient und App unter '
            . 'Benutzerkonten anlegen.'));
        if ($snapshot['feature_codes'] !== []) {
            $codes = [];
            foreach ($snapshot['feature_codes'] as $key => $code) {
                $codes[] = $key . ' ' . $code;
            }
            $add(t('Funktionscodes'), t('3CX-Codes ({codes}) bitte unter Einstellungen > Funktionscodes vergleichen.', [
                'codes' => implode(', ', $codes),
            ]));
        }

        return $r;
    }

    // -------------------------------------------------------------- Anlegen

    /**
     * @param array<string, mixed> $item
     */
    private function create(string $category, array $item, string $audioDir): string
    {
        $data = $item['data'];

        return match ($category) {
            'extensions' => $this->createExtension($data),
            'groups' => $this->createGroup($data),
            'ring_groups' => $this->createRingGroup($data),
            'queues' => $this->createQueue($data),
            'ivrs' => $this->createIvr($data, $audioDir),
            'prompts' => $this->createPrompt((string) $data['name'], (string) $data['file'], $audioDir)[1],
            'trunks' => $this->createTrunk($data),
            'inbound' => $this->createInbound($data),
            'outbound' => $this->createOutbound($data),
            'phones' => $this->createPhone($data),
            'contacts' => $this->createContact($data),
            default => throw new InvalidArgumentException('?'),
        };
    }

    /**
     * @param array<string, mixed> $ext
     */
    private function createExtension(array $ext): string
    {
        $email = (string) $ext['email'];
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $email = '';
        }
        $created = (new ExtensionService($this->pdo, $this->settings))
            ->create((string) $ext['number'], self::displayName($ext), $email);
        $prefix = (string) ($this->settings->get('outbound_prefix', '0') ?: '0');
        $forward = function (array $dest) use ($prefix, $ext): ?string {
            $target = match ($dest['to']) {
                'Extension' => (string) $dest['dn'],
                'External', 'ExternalNumber' => self::dialable((string) $dest['external'], $prefix),
                default => '',
            };

            return preg_match('/^\+?[0-9]{2,32}$/', $target) === 1 && $target !== $ext['number'] ? $target : null;
        };
        $timeout = (int) $ext['ring_timeout'];
        $pin = (string) $ext['voicemail_pin'];
        $this->pdo->prepare(
            'UPDATE extensions SET voicemail_enabled = ?, voicemail_pin = ?, recording_enabled = ?, enabled = ?,'
            . ' outbound_caller_id = ?, ring_timeout_seconds = ?, forward_busy = ?, forward_no_answer = ?,'
            . ' forward_unavailable = ? WHERE id = ?',
        )->execute([
            (int) $ext['voicemail'],
            self::validPin($pin) ? $pin : $created['voicemail_pin'],
            (int) $ext['record'],
            (int) $ext['enabled'],
            self::callerId((string) $ext['caller_id'], $this->snapshotCountry),
            $timeout >= 5 && $timeout <= 120 ? $timeout : 20,
            $forward($ext['forwards']['busy'] ?? ['to' => 'None']),
            $forward($ext['forwards']['no_answer'] ?? ['to' => 'None']),
            $forward($ext['forwards']['unavailable'] ?? ['to' => 'None']),
            $created['id'],
        ]);

        return $ext['number'] . ' ' . $created['display_name'];
    }

    /**
     * @param array<string, mixed> $group
     */
    private function createGroup(array $group): string
    {
        $this->pdo->prepare('INSERT INTO extension_groups (name, description) VALUES (?, ?)')
            ->execute([$group['tx9_name'], t('aus 3CX übernommen')]);
        $id = (int) $this->pdo->lastInsertId();
        $this->addMembers('extension_group_members', 'group_id', $id, $group['members'], (string) $group['tx9_name']);

        return (string) $group['tx9_name'];
    }

    /**
     * @param array<string, mixed> $rg
     */
    private function createRingGroup(array $rg): string
    {
        $number = (new InternalNumbers($this->pdo))->assertFree((string) $rg['number'], 'ring_groups', null);
        $name = self::name((string) $rg['name'], $number);
        if ($rg['strategy'] === 'Paging') {
            $this->pdo->prepare('INSERT INTO paging_groups (name, number) VALUES (?, ?)')->execute([$name, $number]);
            $id = (int) $this->pdo->lastInsertId();
            $this->addMembers('paging_group_members', 'paging_group_id', $id, $rg['members'], $name);
            $this->applyNotes[] = t('Durchsage-Gruppe {number}: festlegen, wer durchsagen '
                . 'darf.', ['number' => $number]);

            return $number . ' ' . $name;
        }
        $strategy = match ($rg['strategy']) {
            'Hunt', 'Prioritized' => 'hunt',
            default => 'ringall',
        };
        $seconds = (int) $rg['ring_time'];
        $fallback = $this->destination($rg['fallback'], $name);
        $this->pdo->prepare(
            'INSERT INTO ring_groups (name, number, strategy, ring_seconds, fallback_type, fallback_id, '
                . 'fallback_number)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $name,
            $number,
            $strategy,
            $seconds >= 5 && $seconds <= 255 ? $seconds : 20,
            ...array_values($fallback->toRow('fallback')),
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $this->addMembers('ring_group_members', 'ring_group_id', $id, $rg['members'], $name);

        return $number . ' ' . $name;
    }

    /**
     * @param array<string, mixed> $queue
     */
    private function createQueue(array $queue): string
    {
        $number = (new InternalNumbers($this->pdo))->assertFree((string) $queue['number'], 'queues', null);
        $name = self::name((string) $queue['name'], $number);
        $ring = (int) $queue['ring_time'];
        $wait = (int) $queue['max_wait'];
        $wrapup = (int) $queue['wrapup'];
        $fallback = $this->destination($queue['fallback'], $name);
        $this->pdo->prepare(
            'INSERT INTO queues (name, number, strategy, agent_ring_seconds, max_wait_seconds, wrapup_seconds,'
            . ' fallback_type, fallback_id, fallback_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $name,
            $number,
            self::QUEUE_STRATEGIES[$queue['strategy']] ?? 'rrmemory',
            $ring >= 5 && $ring <= 255 ? $ring : 15,
            $wait >= 10 && $wait <= 65535 ? $wait : 300,
            $wrapup >= 0 && $wrapup <= 3600 ? $wrapup : 10,
            ...array_values($fallback->toRow('fallback')),
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $this->addMembers('queue_members', 'queue_id', $id, $queue['members'], $name);

        return $number . ' ' . $name;
    }

    /**
     * @param array<string, mixed> $ivr
     */
    private function createIvr(array $ivr, string $audioDir): string
    {
        $promptId = null;
        if ($ivr['prompt_file'] !== null) {
            [$promptId] = $this->createPrompt(self::promptName($ivr), (string) $ivr['prompt_file'], $audioDir);
        }
        if ($ivr['options'] === []) {
            if ($promptId === null) {
                throw new InvalidArgumentException(t('Menü ohne Tasten und ohne Ansage.'));
            }
            $this->ivrTargets[(string) $ivr['number']] = [Destination::PROMPT, $promptId];

            return self::promptName($ivr);
        }
        $number = (string) $ivr['number'];
        $number = preg_match('/^[1-9][0-9]{1,5}$/', $number) === 1
            ? (new InternalNumbers($this->pdo))->assertFree($number, 'ivrs', null)
            : null;
        $name = self::name((string) $ivr['name'], (string) $ivr['number']);
        $timeout = (int) $ivr['timeout'];
        $this->pdo->prepare(
            'INSERT INTO ivrs (name, number, prompt_id, timeout_seconds) VALUES (?, ?, ?, ?)',
        )->execute([$name, $number, $promptId, $timeout >= 1 && $timeout <= 60 ? $timeout : 5]);
        $id = (int) $this->pdo->lastInsertId();
        $this->ivrTargets[(string) $ivr['number']] = [Destination::IVR, $id];

        return trim(($number ?? '') . ' ' . $name);
    }

    /**
     * Tasten und Zeitüberschreitung eines Sprachmenüs, nachdem alle Ziele angelegt sind.
     *
     * @param array<string, mixed> $item
     */
    private function linkIvr(array $item): void
    {
        $ivr = $item['data'];
        $target = $this->ivrTargets[(string) $ivr['number']] ?? null;
        if ($target === null || $target[0] !== Destination::IVR) {
            return;
        }
        $name = (string) $ivr['name'];
        $timeout = $this->destination($ivr['timeout_destination'], $name);
        $this->pdo->prepare('UPDATE ivrs SET timeout_type = ?, timeout_id = ?, timeout_number = ? WHERE id = ?')
            ->execute([...array_values($timeout->toRow('timeout')), $target[1]]);
        $insert = $this->pdo->prepare(
            'INSERT INTO ivr_options (ivr_id, digit, target_type, target_id, target_number) VALUES (?, ?, ?, ?, ?)',
        );
        foreach ($ivr['options'] as $option) {
            $dest = $this->destination($option['destination'], $name . ' / ' . $option['digit']);
            $insert->execute([$target[1], $option['digit'], ...array_values($dest->toRow('target'))]);
        }
    }

    /**
     * @return array{0: int, 1: string} ID und Name der Ansage
     */
    private function createPrompt(string $name, string $file, string $audioDir): array
    {
        $existing = $this->pdo->prepare('SELECT id FROM prompts WHERE name = ?');
        $existing->execute([$name]);
        $id = $existing->fetchColumn();
        if ($id !== false) {
            return [(int) $id, $name];
        }
        $path = $audioDir . '/' . basename($file);
        if (preg_match('/^[0-9a-f]{24}\.wav$/', basename($file)) !== 1 || !is_file($path)) {
            throw new InvalidArgumentException(t('Ansage „{name}“ fehlt im Archiv.', ['name' => $name]));
        }
        $audio = $this->audio->load($path, basename($file));
        $this->pdo->prepare(
            'INSERT INTO prompts (name, kind, description, source, sample_rate, duration_ms, audio, audio_hash)'
            . " VALUES (?, 'prompt', ?, 'upload', ?, ?, ?, ?)",
        )->execute([
            mb_substr($name, 0, 64),
            t('aus 3CX übernommen'),
            $audio['rate'],
            $audio['duration_ms'],
            $audio['audio'],
            hash('sha256', $audio['audio']),
        ]);

        return [(int) $this->pdo->lastInsertId(), $name];
    }

    /**
     * @param array<string, mixed> $trunk
     */
    private function createTrunk(array $trunk): string
    {
        $host = ConfigValue::host((string) $trunk['host']);
        $proxy = (string) $trunk['proxy'];
        $proxy = $proxy !== '' && $proxy !== $host ? ConfigValue::host($proxy) : null;
        $register = (bool) $trunk['register'] && (string) $trunk['username'] !== '';
        if ($register) {
            ConfigValue::identifier((string) $trunk['username']);
            ConfigValue::secret((string) $trunk['secret']);
        }
        $codecs = [];
        foreach ($trunk['codecs'] as $codec) {
            if (isset(self::CODECS[strtoupper((string) $codec)])) {
                $codecs[] = self::CODECS[strtoupper((string) $codec)];
            }
        }
        $port = (int) $trunk['port'];
        $channels = (int) $trunk['channels'];
        $isFirst = (int) $this->pdo->query('SELECT COUNT(*) FROM trunks WHERE '
            . 'is_emergency_trunk = 1')->fetchColumn() === 0;
        $this->pdo->prepare(
            'INSERT INTO trunks (name, provider, host, port, transport, auth_mode, username, secret, outbound_proxy,'
            . ' caller_id_number, main_number, max_channels, codecs, srtp, is_emergency_trunk, priority)'
            . " VALUES (?, ?, ?, ?, 'udp', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 10)",
        )->execute([
            mb_substr((string) $trunk['name'], 0, 64),
            self::provider((string) $trunk['template']),
            $host,
            $port > 0 && $port <= 65535 ? $port : 5060,
            $register ? 'register' : 'ip',
            $register ? $trunk['username'] : null,
            $register ? $trunk['secret'] : null,
            $proxy,
            self::callerId((string) ($trunk['caller_id'] ?: $trunk['main_number']), $this->snapshotCountry),
            self::callerId((string) $trunk['main_number'], $this->snapshotCountry),
            $channels > 0 && $channels < 1000 ? $channels : 0,
            $codecs === [] ? 'alaw,g722,opus' : implode(',', array_unique($codecs)),
            (int) $trunk['srtp'],
            (int) $isFirst,
        ]);
        if ($isFirst) {
            $this->applyNotes[] = t('Trunk „{name}“ ist der Notruf-Trunk.', ['name' => $trunk['name']]);
        }

        return (string) $trunk['name'];
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function createInbound(array $rule): string
    {
        $trunk = $this->pdo->prepare('SELECT id FROM trunks WHERE name = ?');
        $trunk->execute([$rule['trunk']]);
        $trunkId = $trunk->fetchColumn();
        if ($trunkId === false) {
            throw new InvalidArgumentException(t('Trunk „{name}“ gibt es in TX9 nicht; bitte mit übernehmen.', [
                'name' => $rule['trunk'],
            ]));
        }
        $number = ConfigValue::number((string) $rule['number']);
        $office = $this->destination($rule['office'], $number);
        $closed = new Destination(Destination::HANGUP);
        $scheduleId = null;
        if ($rule['with_schedule']) {
            $closed = $this->destination($rule['closed'], $number);
            $scheduleId = $this->schedule();
        }
        $this->pdo->prepare(
            'INSERT INTO dids (number, trunk_id, description, destination_type, destination_id, destination_number,'
            . ' schedule_id, closed_type, closed_id, closed_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $number,
            (int) $trunkId,
            t('aus 3CX übernommen'),
            ...array_values($office->toRow('destination')),
            $scheduleId,
            ...array_values($closed->toRow('closed')),
        ]);

        return $number;
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function createOutbound(array $rule): string
    {
        $trunkIds = [];
        $find = $this->pdo->prepare('SELECT id FROM trunks WHERE name = ?');
        foreach ($rule['routes'] as $route) {
            $find->execute([$route['gateway']]);
            $id = $find->fetchColumn();
            if ($id !== false) {
                $trunkIds[] = (int) $id;
            }
        }
        $trunkIds = array_slice(array_values(array_unique($trunkIds)), 0, 3);
        if ($trunkIds === []) {
            throw new InvalidArgumentException(t('Keiner der Trunks dieser Regel ist in TX9 vorhanden.'));
        }
        $digits = array_values(array_filter($rule['prefixes'], static fn (string $p): bool => ctype_digit($p)));
        sort($digits);
        // 0 … 9 heißt in 3CX „jede Nummer“
        if ($digits === ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9']) {
            $digits = [];
        }
        [$min, $max] = self::lengthRange((string) $rule['lengths']);
        $first = $rule['routes'][0];
        $prepend = preg_match('/^\+?[0-9]{0,15}$/', (string) $first['prepend']) === 1 ? (string) $first['prepend'] : '';
        $this->pdo->prepare(
            'INSERT INTO outbound_rules (name, position, prefixes, min_length, max_length, strip_digits, prepend,'
            . ' trunk1_id, trunk2_id, trunk3_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            mb_substr((string) $rule['name'], 0, 64),
            min(65535, 10 + max(0, (int) $rule['priority']) * 10),
            mb_substr(implode(',', $digits), 0, 255),
            $min,
            $max,
            max(0, min(20, (int) $first['strip'])),
            $prepend,
            $trunkIds[0],
            $trunkIds[1] ?? null,
            $trunkIds[2] ?? null,
        ]);

        return (string) $rule['name'];
    }

    /**
     * @param array<string, mixed> $phone
     */
    private function createPhone(array $phone): string
    {
        $ext = $this->pdo->prepare('SELECT id FROM extensions WHERE number = ?');
        $ext->execute([$phone['extension']]);
        $extId = $ext->fetchColumn();
        $model = trim((string) preg_replace('/^(yealink|snom|grandstream)\s*/i', '', (string) $phone['model']));
        $this->pdo->prepare(
            'INSERT INTO phones (mac, vendor, model, extension_id, prov_secret) VALUES (?, ?, ?, ?, ?)',
        )->execute([
            $phone['mac'],
            $phone['vendor'],
            mb_substr($model, 0, 64),
            $extId === false ? null : (int) $extId,
            SecretGenerator::generate(20),
        ]);
        if ($extId === false) {
            $this->applyNotes[] = t('Telefon {model} ist keiner Nebenstelle zugeordnet.', ['model' => $phone['model']]);
        }

        return trim((string) $phone['model']) . ' · ' . $phone['extension'];
    }

    /**
     * @param array<string, string> $contact
     */
    private function createContact(array $contact): string
    {
        $cut = static fn (string $v, int $n): string => mb_substr(trim($v), 0, $n);
        $this->pdo->prepare(
            'INSERT INTO contacts (owner_user_id, first_name, last_name, company, phone_business, phone_mobile,'
            . ' phone_other, email) VALUES (NULL, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $cut($contact['first_name'], 64),
            $cut($contact['last_name'], 64),
            $cut($contact['company'], 128),
            $cut($contact['phone_business'], 32),
            $cut($contact['phone_mobile'], 32),
            $cut($contact['phone_other'], 32),
            $cut($contact['email'], 255),
        ]);

        return trim($contact['first_name'] . ' ' . $contact['last_name']) ?: $contact['company'];
    }

    // ------------------------------------------------------------- Hilfen

    /**
     * 3CX-Ziel auf ein TX9-Ziel abbilden; Unbekanntes wird zu „Auflegen“ mit Hinweis.
     *
     * @param array{to: string, dn: string, external: string} $dest
     */
    private function destination(array $dest, string $context): Destination
    {
        $dn = (string) $dest['dn'];
        $byNumber = function (string $table) use ($dn): ?int {
            if ($dn === '') {
                return null;
            }
            $stmt = $this->pdo->prepare("SELECT id FROM {$table} WHERE number = ?");
            $stmt->execute([$dn]);
            $id = $stmt->fetchColumn();

            return $id === false ? null : (int) $id;
        };
        $result = match ($dest['to']) {
            'None', 'EndCall', '' => new Destination(Destination::HANGUP),
            'Extension' => $this->found(Destination::EXTENSION, $byNumber('extensions')),
            'VoiceMail' => $this->found(Destination::VOICEMAIL, $byNumber('extensions')),
            'RingGroup' => $this->found(Destination::RING_GROUP, $byNumber('ring_groups')),
            'Queue' => $this->found(Destination::QUEUE, $byNumber('queues')),
            'IVR' => isset($this->ivrTargets[$dn])
                ? new Destination($this->ivrTargets[$dn][0], $this->ivrTargets[$dn][1])
                : $this->found(Destination::IVR, $byNumber('ivrs')),
            'External', 'ExternalNumber' => preg_match(
                '/^\+?[0-9]{3,20}$/',
                $n = (string) preg_replace('/[\s\/()-]/', '', (string) $dest['external']),
            ) === 1 ? new Destination(Destination::EXTERNAL, null, $n) : null,
            default => null,
        };
        if ($result === null) {
            $this->applyNotes[] = t('{context}: Ziel {target} gibt es in TX9 nicht, dort wird aufgelegt. Bitte '
                . 'prüfen.', [
                'context' => $context,
                'target' => self::describe($dest),
            ]);

            return new Destination(Destination::HANGUP);
        }

        return $result;
    }

    private function found(string $type, ?int $id): ?Destination
    {
        return $id === null ? null : new Destination($type, $id);
    }

    private function schedule(): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM schedules WHERE name IN (?, ?) ORDER BY id');
        $stmt->execute([self::SCHEDULE_NAME, self::OLD_SCHEDULE_NAME]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $hours = [];
        foreach (BusinessHours::DAYS as $day => $_) {
            $hours[$day] = $day <= 5 ? [['08:00', '17:00']] : [];
        }
        $this->pdo->prepare(
            'INSERT INTO schedules (name, hours, breaks, austrian_holidays, closed_dates)'
                . ' VALUES (?, ?, \'{}\', 1, \'\')',
        )->execute([self::SCHEDULE_NAME, BusinessHours::encode($hours)]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param list<string> $members Nebenstellennummern
     */
    private function addMembers(string $table, string $column, int $id, array $members, string $context): void
    {
        $find = $this->pdo->prepare('SELECT id FROM extensions WHERE number = ?');
        $insert = $this->pdo->prepare(
            "INSERT IGNORE INTO {$table} ({$column}, extension_id, position) VALUES (?, ?, ?)",
        );
        $missing = [];
        foreach (array_values($members) as $position => $number) {
            $find->execute([$number]);
            $extId = $find->fetchColumn();
            if ($extId === false) {
                $missing[] = $number;
                continue;
            }
            $insert->execute([$id, (int) $extId, $position]);
        }
        if ($missing !== []) {
            $this->applyNotes[] = t('{context}: Mitglieder {numbers} fehlen in TX9.', [
                'context' => $context,
                'numbers' => implode(', ', $missing),
            ]);
        }
    }

    /**
     * @param list<string> $notes
     */
    private function numberStatus(string $number, array &$notes): string
    {
        if (preg_match('/^[1-9][0-9]{1,5}$/', $number) !== 1) {
            $notes[] = t('Nummer „{number}“ passt nicht zu TX9 (2 bis 6 Ziffern).', ['number' => $number]);

            return self::UNSUPPORTED;
        }
        if (in_array($number, ExtensionNumber::EMERGENCY_NUMBERS, true)) {
            $notes[] = t('{number} ist eine Notrufnummer.', ['number' => $number]);

            return self::UNSUPPORTED;
        }

        return $this->numberTaken($number) ? self::EXISTS : self::NEW;
    }

    private function numberTaken(string $number): bool
    {
        try {
            (new InternalNumbers($this->pdo))->assertFree($number, '', null);

            return false;
        } catch (InvalidArgumentException) {
            return true;
        }
    }

    private function exists(string $table, string $column, string $value): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} = ?");
        $stmt->execute([$value]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * @param list<string> $notes
     * @param array<string, mixed> $data
     * @param array<string, string> $facts
     * @return array<string, mixed>
     */
    private static function item(
        string $key,
        string $label,
        string $status,
        array $notes,
        array $data,
        array $facts,
    ): array {
        return [
            'key' => $key,
            'label' => $label,
            'status' => $status,
            'notes' => $notes,
            'facts' => $facts,
            'data' => $data,
        ];
    }

    /**
     * @param array<string, mixed> $ext
     */
    private static function displayName(array $ext): string
    {
        $name = trim($ext['first_name'] . ' ' . $ext['last_name']);

        return $name !== '' ? mb_substr($name, 0, 128) : t('Nebenstelle {number}', ['number' => $ext['number']]);
    }

    private static function groupName(string $name): string
    {
        return $name === BackupReader::DEFAULT_GROUP ? t('3CX-Standardgruppe') : mb_substr($name, 0, 64);
    }

    private static function name(string $name, string $number): string
    {
        $name = trim($name);

        return mb_substr($name !== '' ? $name : $number, 0, 64);
    }

    /**
     * @param array<string, mixed> $ivr
     */
    private static function promptName(array $ivr): string
    {
        return mb_substr(t('3CX: {name}', ['name' => $ivr['name']]), 0, 64);
    }

    private static function validPin(string $pin): bool
    {
        return preg_match('/^[0-9]{4,12}$/', $pin) === 1;
    }

    private static function forwardLabel(string $kind): string
    {
        return match ($kind) {
            'busy' => t('besetzt'),
            'no_answer' => t('keine Annahme'),
            default => t('nicht angemeldet'),
        };
    }

    /**
     * @param array{to: string, dn: string, external: string} $dest
     */
    public static function describe(array $dest): string
    {
        $label = match ($dest['to']) {
            'None', 'EndCall', '' => t('Auflegen'),
            'Extension' => t('Nebenstelle'),
            'VoiceMail' => t('Mailbox'),
            'RingGroup' => t('Klingelgruppe'),
            'Queue' => t('Warteschlange'),
            'IVR' => t('Sprachmenü'),
            'External', 'ExternalNumber' => t('Externe Rufnummer'),
            default => (string) $dest['to'],
        };
        $suffix = in_array($dest['to'], ['External', 'ExternalNumber'], true)
            ? (string) $dest['external']
            : (string) $dest['dn'];

        return trim($label . ' ' . $suffix);
    }

    /**
     * @param array{to: string, dn: string, external: string} $a
     * @param array{to: string, dn: string, external: string} $b
     */
    private static function sameDestination(array $a, array $b): bool
    {
        return $a['to'] === $b['to'] && $a['dn'] === $b['dn'] && $a['external'] === $b['external'];
    }

    private static function isPlainNumber(string $number): bool
    {
        return preg_match('/^\+?[0-9]{3,20}$/', (string) preg_replace('/[\s\/()-]/', '', $number)) === 1;
    }

    /**
     * 0043… / 0… / +43… → +43…
     */
    public static function e164(string $number, string $cc): string
    {
        $number = (string) preg_replace('/[\s\/()-]/', '', $number);
        if (str_starts_with($number, '+')) {
            return $number;
        }
        if (str_starts_with($number, '00')) {
            return '+' . substr($number, 2);
        }
        if (str_starts_with($number, '0')) {
            return '+' . $cc . substr($number, 1);
        }
        if (str_starts_with($number, $cc) && strlen($number) > 8) {
            return '+' . $number;
        }

        return '+' . $cc . $number;
    }

    private static function callerId(string $number, string $cc): ?string
    {
        $number = (string) preg_replace('/[\s\/()-]/', '', $number);
        if (!self::isPlainNumber($number)) {
            return null;
        }

        return self::e164($number, $cc);
    }

    /**
     * Externe Nummer so, wie man sie in TX9 wählt: mit Amtsholung.
     */
    private static function dialable(string $number, string $prefix): string
    {
        $number = (string) preg_replace('/[\s\/()-]/', '', $number);
        if (str_starts_with($number, '+')) {
            $number = '00' . substr($number, 1);
        }

        return $number === '' ? '' : $prefix . $number;
    }

    /**
     * @return array{0: int, 1: int} kleinste und größte Länge, 0 = beliebig
     */
    private static function lengthRange(string $lengths): array
    {
        preg_match_all('/[0-9]+/', $lengths, $m);
        $values = array_map('intval', $m[0]);
        $values = array_values(array_filter($values, static fn (int $v): bool => $v > 0 && $v < 100));
        if ($values === []) {
            return [0, 0];
        }

        return [min($values), max($values)];
    }

    private static function provider(string $template): string
    {
        $name = preg_replace('/\.pv\.xml$/i', '', basename($template));

        return mb_substr((string) $name, 0, 128);
    }

    private static function vendor(string $text): ?string
    {
        $text = strtolower($text);

        return match (true) {
            str_contains($text, 'yealink') => 'yealink',
            str_contains($text, 'snom') => 'snom',
            str_contains($text, 'grandstream'), (bool) preg_match('/\b(gxp|grp|gxv|ht8)/', $text) => 'grandstream',
            default => null,
        };
    }

    public static function formatMac(string $mac): string
    {
        return strlen($mac) === 12 ? strtoupper(implode(':', str_split($mac, 2))) : $mac;
    }
}
