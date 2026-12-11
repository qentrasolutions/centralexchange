<?php

declare(strict_types=1);

namespace Tx9\Asterisk;

use Tx9\Event\EventLog;
use Tx9\Event\Severity;
use Tx9\Mail\MailSettings;
use Tx9\Mesh\MeshSettings;
use Tx9\Pbx\PbxEngine;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\FollowMe;
use Tx9\Telephony\MobileDevices;
use Tx9\Telephony\Supervision;
use PDO;
use RuntimeException;

/**
 * Liest Nebenstellen, Trunks und Durchwahlen, erzeugt die Asterisk-Dateien,
 * schreibt sie atomar und lässt Asterisk neu laden.
 */
final class AsteriskConfigurator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ConfigGenerator $generator,
        private readonly PbxEngine $engine,
        private readonly SettingsRepository $settings,
        private readonly EventLog $events,
        private readonly string $directory,
        private readonly string $tlsDirectory = AsteriskFactory::DEFAULT_TLS_DIR,
        private readonly string $soundsDirectory = FeatureGenerator::DEFAULT_SOUNDS_DIR,
        private readonly string $recordingsDirectory = FeatureGenerator::DEFAULT_RECORDINGS_DIR,
        private readonly string $promptInboxDirectory = FeatureGenerator::DEFAULT_PROMPT_INBOX_DIR,
        private readonly string $mailCommand = '',
        private readonly string $faxSpoolDirectory = FaxGenerator::DEFAULT_SPOOL_DIR,
        private readonly string $emergencySpool = '',
        private readonly string $callbackSpoolDirectory = QueueCallbackGenerator::DEFAULT_SPOOL_DIR,
    ) {
    }

    /** Rückruf-Anforderungen und Ergebnisse zwischen Asterisk und TX9 */
    public function callbackSpoolDirectory(): string
    {
        return $this->callbackSpoolDirectory;
    }

    /** Ein- und Ausgang der Faxe zwischen Asterisk und TX9 */
    public function faxSpoolDirectory(): string
    {
        return $this->faxSpoolDirectory;
    }

    /** Per Telefon aufgenommene Ansagen, bevor TX9 sie übernimmt */
    public function promptInboxDirectory(): string
    {
        return $this->promptInboxDirectory;
    }

    /** SIP über TLS (Port 5061) steht bereit, sobald ein Zertifikat eingesetzt ist. */
    public function tlsAvailable(): bool
    {
        return is_file($this->tlsDirectory . '/fullchain.pem') && file_exists($this->tlsDirectory . '/privkey.pem');
    }

    public function recordingsDirectory(): string
    {
        return $this->recordingsDirectory;
    }

    /**
     * Gruppen, Klingelgruppen, Warteschlangen, Menüs, Geschäftszeiten, Regeln …
     */
    public function data(): PbxData
    {
        $members = function (string $table, string $key): array {
            $map = [];
            $rows = $this->pdo->query(
                "SELECT {$key} AS owner, extension_id FROM {$table} ORDER BY position, extension_id",
            );
            foreach ($rows->fetchAll() as $row) {
                $map[(int) $row['owner']][] = (int) $row['extension_id'];
            }

            return $map;
        };
        $withMembers = static function (array $rows, array $map): array {
            foreach ($rows as &$row) {
                $row['members'] = $map[(int) $row['id']] ?? [];
            }

            return $rows;
        };
        $options = [];
        foreach ($this->pdo->query('SELECT * FROM ivr_options ORDER BY ivr_id, digit')->fetchAll() as $row) {
            $options[(int) $row['ivr_id']][] = $row;
        }
        $ivrs = $this->pdo->query('SELECT * FROM ivrs ORDER BY id')->fetchAll();
        foreach ($ivrs as &$ivr) {
            $ivr['options'] = $options[(int) $ivr['id']] ?? [];
        }
        unset($ivr);
        $restrictions = $withMembers(
            $this->pdo->query('SELECT * FROM call_restrictions WHERE enabled = 1 ORDER BY id')->fetchAll(),
            $members('call_restriction_extensions', 'restriction_id'),
        );
        $exemptGroups = [];
        $groupRows = $this->pdo->query('SELECT restriction_id, group_id FROM call_restriction_groups')->fetchAll();
        foreach ($groupRows as $row) {
            $exemptGroups[(int) $row['restriction_id']][] = (int) $row['group_id'];
        }
        foreach ($restrictions as &$restriction) {
            $restriction['exempt_extensions'] = $restriction['members'];
            $restriction['exempt_groups'] = $exemptGroups[(int) $restriction['id']] ?? [];
        }
        unset($restriction);
        $blocked = function (string $direction): array {
            $stmt = $this->pdo->prepare(
                'SELECT number FROM blocked_numbers WHERE direction IN (?, \'both\') ORDER BY number',
            );
            $stmt->execute([$direction]);

            return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        };
        $prompts = [];
        foreach ($this->pdo->query('SELECT id, kind, sample_rate FROM prompts')->fetchAll() as $row) {
            $prompts[(int) $row['id']] = ['kind' => (string) $row['kind'], 'rate' => (int) $row['sample_rate']];
        }

        $spy = Supervision::loadAll($this->pdo);
        $mesh = MeshSettings::fromSettings($this->settings->all());

        return new PbxData(
            groups: $withMembers(
                $this->pdo->query('SELECT * FROM extension_groups ORDER BY id')->fetchAll(),
                $members('extension_group_members', 'group_id'),
            ),
            ringGroups: $withMembers(
                $this->pdo->query('SELECT * FROM ring_groups ORDER BY id')->fetchAll(),
                $members('ring_group_members', 'ring_group_id'),
            ),
            queues: $withMembers(
                $this->pdo->query('SELECT * FROM queues ORDER BY id')->fetchAll(),
                $members('queue_members', 'queue_id'),
            ),
            ivrs: $ivrs,
            schedules: $this->schedules(),
            outboundRules: $this->pdo->query(
                'SELECT * FROM outbound_rules WHERE enabled = 1 ORDER BY position, id',
            )->fetchAll(),
            // Verbindungen zu Knoten im Verbund erzeugt MeshGenerator
            siteLinks: $this->pdo->query('SELECT * FROM site_links WHERE enabled = 1 AND mesh = 0 ORDER BY id')
                ->fetchAll(),
            contacts: $this->pdo->query('SELECT * FROM contacts WHERE owner_user_id IS NULL ORDER BY id')->fetchAll(),
            blockedNumbers: $blocked('inbound'),
            prompts: $prompts,
            blockedOutbound: $blocked('outbound'),
            restrictions: $restrictions,
            year: (int) gmdate('Y'),
            followMe: FollowMe::loadAll($this->pdo),
            spyTargets: $spy['targets'],
            spyGroups: $spy['groups'],
            parkingLots: $this->pdo->query('SELECT * FROM parking_lots ORDER BY id')->fetchAll(),
            conferenceRooms: $withMembers(
                $this->pdo->query('SELECT * FROM conference_rooms ORDER BY id')->fetchAll(),
                $members('conference_moderators', 'room_id'),
            ),
            pagingGroups: self::pagingGroups($this->pdo, $withMembers, $members),
            mesh: $mesh,
            meshNodes: $mesh->enabled
                ? $this->pdo->query("SELECT * FROM mesh_nodes WHERE sip_host <> '' ORDER BY node_id")->fetchAll()
                : [],
            meshGuests: $mesh->enabled
                ? $this->pdo->query('SELECT * FROM mesh_guests ORDER BY endpoint')->fetchAll()
                : [],
            faxBoxes: $this->pdo->query('SELECT * FROM fax_boxes ORDER BY id')->fetchAll(),
            emergencyNumbers: self::emergencyNumbers($this->pdo),
        );
    }

    /**
     * Aktive Notrufnummern; vor der Migration null (fest eingebaute Nummern).
     *
     * @return list<array<string, mixed>>|null
     */
    private static function emergencyNumbers(PDO $pdo): ?array
    {
        try {
            return $pdo->query('SELECT * FROM emergency_numbers WHERE enabled = 1 ORDER BY position, id')->fetchAll();
        } catch (\PDOException) {
            return null;
        }
    }

    /**
     * Durchsage-Gruppen mit Mitgliedern (members) und Berechtigten (senders).
     *
     * @return list<array<string, mixed>>
     */
    private static function pagingGroups(PDO $pdo, callable $withMembers, callable $members): array
    {
        $groups = $withMembers(
            $pdo->query('SELECT * FROM paging_groups ORDER BY priority, id')->fetchAll(),
            $members('paging_group_members', 'paging_group_id'),
        );
        $senders = $members('paging_group_senders', 'paging_group_id');
        foreach ($groups as &$group) {
            $group['senders'] = $senders[(int) $group['id']] ?? [];
        }
        unset($group);

        return $groups;
    }

    /**
     * @return array<string, string> Dateiname => Inhalt
     */
    public function render(): array
    {
        $extensions = $this->pdo->query('SELECT * FROM extensions WHERE enabled = 1 ORDER BY number')->fetchAll();
        // Per QR-Code verbundene Smartphones: eigener Endpunkt je Gerät
        $mobile = MobileDevices::activeByExtension($this->pdo);
        // Tischtelefone: SRTP-Pflicht nur, wenn alle Telefone der Nebenstelle über TLS laufen
        $deskTls = $this->pdo->query(
            "SELECT extension_id, MIN(transport = 'tls') FROM phones"
            . ' WHERE extension_id IS NOT NULL GROUP BY extension_id',
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        foreach ($extensions as &$extension) {
            $extension['mobile_devices'] = $mobile[(int) $extension['id']] ?? [];
            $extension['desk_srtp'] = (int) ($deskTls[(int) $extension['id']] ?? 0) === 1;
        }
        unset($extension);
        $trunks = $this->pdo->query('SELECT * FROM trunks WHERE enabled = 1 ORDER BY priority, id')->fetchAll();
        $dids = $this->pdo->query('SELECT * FROM dids ORDER BY number')->fetchAll();

        $settings = $this->settings->all();
        // SIP über TLS nur, wenn ein Zertifikat eingesetzt ist (install.sh legt anfangs ein selbst signiertes ab).
        $cert = $this->tlsDirectory . '/fullchain.pem';
        $key = $this->tlsDirectory . '/privkey.pem';
        if (is_file($cert) && file_exists($key)) {
            $settings['tls_cert_file'] = $cert;
            $settings['tls_key_file'] = $key;
        }

        $settings['sounds_dir'] = $this->soundsDirectory;
        $settings['recordings_dir'] = $this->recordingsDirectory;
        $settings['prompt_inbox_dir'] = $this->promptInboxDirectory;
        $settings['fax_spool_dir'] = $this->faxSpoolDirectory;
        $settings['queue_callback_dir'] = $this->callbackSpoolDirectory;
        // Sprachnachrichten per E-Mail nur mit eingerichtetem Versand (Einstellungen > E-Mail)
        try {
            $mail = MailSettings::fromSettings($settings);
            $settings['voicemail_mail'] = $mail->sendsVoicemail() && $this->mailCommand !== '' ? '1' : '0';
        } catch (\Throwable) {
            $settings['voicemail_mail'] = '0';
        }
        $settings['mail_command'] = $this->mailCommand;
        // Notrufe meldet der Wählplan über eine Datei in der Mail-Warteschlange (bin/tx9 mail:run)
        $settings['emergency_spool'] = $this->emergencySpool;

        return $this->generator->generate($extensions, $trunks, $dids, $settings, $this->data());
    }

    /**
     * @return bool true, wenn sich etwas geändert hat und Asterisk neu geladen wurde
     */
    public function apply(bool $force = false): bool
    {
        $files = $this->render();
        $sounds = $this->pdo->query('SELECT id, kind, sample_rate, audio_hash FROM prompts ORDER BY id')->fetchAll();
        $hash = hash('sha256', serialize([$files, $sounds]));
        if (!$force && $hash === $this->settings->get('asterisk_config_hash')) {
            return false;
        }

        if (!is_dir($this->directory) || !is_writable($this->directory)) {
            throw new RuntimeException(
                "Konfigurationsverzeichnis {$this->directory} fehlt oder ist nicht beschreibbar.",
            );
        }

        foreach ($files as $name => $content) {
            $this->writeAtomic($this->directory . '/' . $name, $content);
        }
        $this->writeSounds($sounds);
        $this->writeCallbackOffers();

        try {
            $this->engine->reload();
        } catch (RuntimeException $e) {
            $message = 'Neu laden fehlgeschlagen: ' . $e->getMessage();
            $this->events->record(Severity::Error, 'Asterisk', 'TX9-4002', $message);
            throw $e;
        }

        $this->settings->set('asterisk_config_hash', $hash);
        $this->settings->set('asterisk_applied_at', gmdate('Y-m-d H:i:s'));
        $this->events->record(Severity::Info, 'Asterisk', 'TX9-4001', 'Konfiguration übernommen und neu geladen.');

        return true;
    }

    private function writeAtomic(string $path, string $content): void
    {
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $content) === false) {
            throw new RuntimeException("Konnte {$path} nicht schreiben.");
        }
        // Asterisk läuft als eigener Benutzer und liest über die Gruppe.
        chmod($tmp, 0640);
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Konnte {$path} nicht ersetzen.");
        }
    }

    /**
     * Ansagen als prompt-<id>.wav (8 kHz) bzw. .wav16 (16 kHz), Wartemusik in
     * moh-<id>/. Nicht mehr benutzte Dateien werden entfernt.
     *
     * @param list<array<string, mixed>> $sounds
     */
    private function writeSounds(array $sounds): void
    {
        $dir = rtrim($this->soundsDirectory, '/');
        if ($sounds === [] && !is_dir($dir)) {
            return;
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            throw new RuntimeException("Verzeichnis für Ansagen {$dir} fehlt oder ist nicht beschreibbar.");
        }
        $keep = [];
        $audio = $this->pdo->prepare('SELECT audio FROM prompts WHERE id = ?');
        foreach ($sounds as $sound) {
            $id = (int) $sound['id'];
            $extension = (int) $sound['sample_rate'] === 16000 ? 'wav16' : 'wav';
            if ($sound['kind'] === 'moh') {
                $sub = "{$dir}/moh-{$id}";
                if (!is_dir($sub)) {
                    mkdir($sub, 02750);
                }
                $path = "{$sub}/music.{$extension}";
                $keep[] = "moh-{$id}";
            } else {
                $path = "{$dir}/prompt-{$id}.{$extension}";
                $keep[] = basename($path);
            }
            $marker = $path . '.' . substr((string) $sound['audio_hash'], 0, 16);
            if (is_file($path) && is_file($marker)) {
                continue;
            }
            $audio->execute([$id]);
            $this->writeAtomic($path, (string) $audio->fetchColumn());
            foreach (glob($path . '.*') ?: [] as $old) {
                @unlink($old);
            }
            touch($marker);
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || !preg_match('/^(prompt|moh)-/', $entry)) {
                continue;
            }
            $base = preg_replace('/^(prompt-\d+\.wav16?|moh-\d+).*$/', '$1', $entry);
            if (in_array($base, $keep, true)) {
                continue;
            }
            if (is_dir("{$dir}/{$entry}")) {
                array_map('unlink', glob("{$dir}/{$entry}/*") ?: []);
                @rmdir("{$dir}/{$entry}");
            } else {
                @unlink("{$dir}/{$entry}");
            }
        }
    }

    /** Systemansagen von Asterisk (Debian/Ubuntu-Paket, Installation aus dem Quellcode) */
    public const SYSTEM_SOUND_DIRS = ['/usr/share/asterisk/sounds', '/var/lib/asterisk/sounds'];

    /**
     * Rückruf-Angebot ohne eigene Ansage: aus Systemansagen zusammensetzen. Fehlt ein Teil,
     * bleibt die Schlange ohne gesprochenes Angebot (die Taste wirkt trotzdem); das
     * Ereignisprotokoll sagt Bescheid.
     */
    private function writeCallbackOffers(): void
    {
        $keys = $this->pdo->query(
            'SELECT DISTINCT callback_key FROM queues WHERE callback_enabled = 1 AND callback_prompt_id IS NULL',
        )->fetchAll(PDO::FETCH_COLUMN);
        if ($keys === []) {
            return;
        }
        $language = ConfigGenerator::promptLanguage($this->settings->all());
        foreach ($keys as $key) {
            $key = QueueCallbackGenerator::key(['callback_key' => (string) $key]);
            $built = QueueCallbackGenerator::buildOfferSound(
                self::SYSTEM_SOUND_DIRS,
                $language,
                $key,
                $this->soundsDirectory,
            );
            if (!$built) {
                $this->events->record(
                    Severity::Warning,
                    'Asterisk',
                    'TX9-4010',
                    "Rückruf-Angebot für Taste {$key} fehlt: Systemansagen nicht gefunden. "
                        . 'Bitte unter Warteschlangen eine eigene Ansage auswählen.',
                );
            }
        }
    }

    /**
     * Geschäftszeiten mit ihren Feiertagen (Schlüssel holidays).
     *
     * @return list<array<string, mixed>>
     */
    private function schedules(): array
    {
        $holidays = [];
        foreach ($this->pdo->query('SELECT * FROM schedule_holidays ORDER BY date_from, id')->fetchAll() as $row) {
            $holidays[(int) $row['schedule_id']][] = $row;
        }
        $schedules = [];
        foreach ($this->pdo->query('SELECT * FROM schedules ORDER BY id')->fetchAll() as $schedule) {
            $schedule['holidays'] = $holidays[(int) $schedule['id']] ?? [];
            $schedules[] = $schedule;
        }

        return $schedules;
    }
}
