<?php

declare(strict_types=1);

namespace Tx9\Provisioning;

use Tx9\Mesh\MeshSettings;
use Tx9\Network\NetworkSettings;
use Tx9\Admin\Modules\ContactsModule;
use Tx9\Event\EventLog;
use Tx9\Event\Severity;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Settings\SettingsRepository;
use Tx9\Asterisk\PagingGenerator;
use Tx9\Telephony\Codecs;
use Tx9\Telephony\FeatureCodes;
use Tx9\Telephony\Paging;
use Tx9\Telephony\SecretGenerator;
use PDO;

/**
 * Provisionierung von Tischtelefonen per HTTPS (F-END-02).
 *
 * Jedes Telefon hat einen eigenen Zugang (HTTP Basic Auth): Benutzername ist
 * seine MAC-Adresse, das Passwort erzeugt die Anlage. Damit bekommt es nur
 * seine eigene Konfiguration, sein persönliches Telefonbuch und das
 * Firmentelefonbuch. Wer den Zugang eines Telefons kennt, sieht also nie die
 * SIP-Passwörter anderer Nebenstellen.
 *
 * Der gemeinsame „Erstzugang“ ist für Telefone, die ihren eigenen Zugang noch
 * nicht kennen (DHCP-Option 66, GDMS, ältere Einrichtungen). Er gilt nur,
 * solange er im Webinterface geöffnet ist, und liefert nur die Konfiguration
 * von Telefonen, die sich noch nie mit eigenem Zugang gemeldet haben. Diese
 * Konfiguration enthält den eigenen Zugang, das Telefon wechselt also beim
 * nächsten Abruf von selbst.
 *
 *   /provision/<mac>.cfg          Yealink
 *   /provision/snom<mac>.xml      Snom
 *   /provision/cfg<mac>.xml       Grandstream
 *   /provision/phonebook-yealink.xml, phonebook-snom.xml, phonebook.xml (Grandstream)
 *                                 Firmentelefonbuch und Nebenstellen
 *   /provision/phonebook-yealink-<mac>.xml   persönliches Telefonbuch (Yealink, zweites Telefonbuch)
 *   /provision/phonebook-snom-<mac>.xml      Firma und persönlich (Snom kennt nur eines)
 *   /provision/pb-<mac>/phonebook.xml        Firma und persönlich (Grandstream)
 *   /provision/t/<mac>/<schlüssel>/<telefonbuch>
 *                                 dieselben Telefonbücher mit Schlüssel im Pfad statt Basic Auth
 *                                 (so stehen sie in der Konfiguration, Yealink V81 kann kein user:pass@)
 *   /provision/favorite_setting.xml, super_search.xml
 *                                 Yealink-Vorlagen für Verzeichnisliste und Suche (ohne Zugang)
 *
 * Telefone, die eine Konfiguration abrufen, aber nicht angelegt sind,
 * erscheinen im Webinterface unter „Neue Telefone“ (wie bei 3CX): mit MAC,
 * Modell, Adresse, zuletzt gesehen und ob sie den Erstzugang mitschicken. Der
 * erste Abruf landet im Ereignisprotokoll. Ein unbekanntes Telefon bekommt nie
 * eine Konfiguration und damit nie ein SIP-Passwort. Weist der Administrator
 * ihm eine Nebenstelle zu, darf genau dieses Telefon den Erstzugang
 * {@see self::ENROLLMENT_HOURS} Stunden lang nutzen, auch wenn er sonst
 * geschlossen ist.
 */
final class Provisioning
{
    /** So lange bleibt der Erstzugang nach dem Öffnen gültig. */
    public const ENROLLMENT_HOURS = 24;

    /** Höchstens so viele unbekannte Telefone merken (Schutz vor Müll in der Datenbank). */
    private const MAX_DISCOVERIES = 500;

    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly EventLog $events,
    ) {
    }

    /**
     * Erstzugang und Adresse für die Anzeige im Webinterface.
     *
     * url_with_auth ist zugleich der Wert für DHCP-Option 66.
     *
     * @return array{
     *   url: string, username: string, password: string, host: string, open_until: string, url_with_auth: string
     * }
     */
    public function access(string $fallbackHost = ''): array
    {
        $username = $this->settings->get('provisioning_username');
        $password = $this->settings->get('provisioning_password');
        if ($username === '' || $password === '') {
            $username = 'tx9' . strtolower(substr(SecretGenerator::generate(16), 0, 8));
            $password = SecretGenerator::generate(20);
            $this->settings->set('provisioning_username', $username);
            $this->settings->set('provisioning_password', $password);
        }
        $host = $this->host($fallbackHost);

        return [
            'url' => 'https://' . $host . '/provision/',
            'username' => $username,
            'password' => $password,
            'host' => $host,
            'open_until' => $this->enrollmentOpen() ? $this->settings->get('provisioning_enrollment_until') : '',
            'url_with_auth' => self::urlWithAuth($username, $password, $host),
        ];
    }

    /**
     * Adresse mit Erstzugang, so wie sie im Telefon oder als DHCP-Option 66 steht.
     */
    public static function urlWithAuth(string $username, string $password, string $host): string
    {
        return 'https://' . rawurlencode($username) . ':' . rawurlencode($password) . '@' . $host . '/provision/';
    }

    /** Wert für DHCP-Option 66: die Adresse mit Erstzugang. */
    public function dhcpOption66(string $fallbackHost = ''): string
    {
        return $this->access($fallbackHost)['url_with_auth'];
    }

    public function enrollmentOpen(): bool
    {
        $until = $this->settings->get('provisioning_enrollment_until');

        return $until !== '' && $until > gmdate('Y-m-d H:i:s');
    }

    public function openEnrollment(int $hours = self::ENROLLMENT_HOURS): string
    {
        $until = gmdate('Y-m-d H:i:s', time() + $hours * 3600);
        $this->settings->set('provisioning_enrollment_until', $until);

        return $until;
    }

    public function closeEnrollment(): void
    {
        $this->settings->set('provisioning_enrollment_until', '');
    }

    /** Neuer Erstzugang; der alte gilt sofort nicht mehr. */
    public function regenerateAccess(): void
    {
        $this->settings->set('provisioning_username', '');
        $this->settings->set('provisioning_password', '');
        $this->access();
    }

    /**
     * Eigener Zugang eines Telefons; das Passwort wird beim ersten Bedarf erzeugt.
     *
     * @return array{username: string, password: string, url: string, url_with_auth: string, host: string}
     */
    public function phoneAccess(int $phoneId, string $fallbackHost = ''): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, mac, prov_secret FROM phones WHERE id = ?');
        $stmt->execute([$phoneId]);
        $phone = $stmt->fetch();
        if ($phone === false) {
            return null;
        }
        $host = $this->host($fallbackHost);
        $mac = (string) $phone['mac'];
        $secret = $this->ensureSecret($phone);

        return [
            'username' => $mac,
            'password' => $secret,
            'url' => 'https://' . $host . '/provision/',
            'url_with_auth' => 'https://' . $mac . ':' . rawurlencode($secret) . '@' . $host . '/provision/',
            'host' => $host,
        ];
    }

    /**
     * Neues Passwort für ein Telefon. Es muss sich danach einmal über den
     * Erstzugang oder den Hersteller-Dienst neu melden.
     */
    public function regenerateSecret(int $phoneId): void
    {
        $this->pdo->prepare('UPDATE phones SET prov_secret = ?, enrolled_at = NULL WHERE id = ?')
            ->execute([SecretGenerator::generate(20), $phoneId]);
    }

    /**
     * Passwort, das TX9 den Telefonen für ihre Weboberfläche setzt (leer: nicht ändern).
     */
    public function adminPassword(): string
    {
        return $this->settings->get('phone_admin_password');
    }

    public function serve(Request $request): Response
    {
        $host = $this->host((string) ($request->header('Host') ?? ''));
        $file = substr($request->path, strlen('/provision/'));
        // Telefonbuch mit Schlüssel im Pfad: /provision/t/<mac>/<schlüssel>/<datei>
        $token = null;
        if (preg_match('#^t/([0-9a-f]{12})/([0-9a-f]{32})/(.+)$#', $file, $m)) {
            $token = [$m[1], $m[2]];
            $file = $m[3];
        }
        $route = self::route($file);
        if ($route !== null && $route['type'] === 'config' && $token === null) {
            $this->discover($route['mac'], $route['vendor'], $request);
        }

        if ($route !== null && $route['type'] === 'template') {
            // Verzeichnis-Vorlagen für Yealink: gleich für alle Telefone, ohne Geheimnisse
            return self::xml($route['vendor'] === 'favorite'
                ? Phonebook::yealinkDirectorySetting()
                : Phonebook::yealinkSuperSearch());
        }

        if ($token !== null) {
            // Der Schlüssel gilt nur für Telefonbücher, nie für die Konfiguration
            $self = $route !== null && $route['type'] === 'phonebook'
                ? $this->authenticatePhonebookToken($token[0], $token[1])
                : null;
            if ($self === null) {
                $this->warn(t('Telefonbuch-Abruf mit falschem Schlüssel von {ip}', ['ip' => $request->clientIp()]));

                return self::forbidden();
            }
            $credentials = [$token[0], ''];
        } else {
            $credentials = $request->basicAuth();
            $self = $credentials === null ? null : $this->authenticatePhone($credentials[0], $credentials[1]);
        }
        $shared = $credentials !== null && $self === null && $this->isSharedAccess($credentials[0], $credentials[1]);
        if ($self === null && !$shared) {
            if ($credentials !== null) {
                $this->warn(t('Abruf mit falschem Zugang von {ip}', ['ip' => $request->clientIp()]));
            }

            return self::unauthorized();
        }
        if ($route === null) {
            return self::notFound();
        }

        if ($self !== null && $self['blocked_at'] !== null) {
            $this->warn(t('Gesperrtes Telefon {mac} wollte {file} abrufen ({ip}).', [
                'mac' => self::formatMac((string) $self['mac']),
                'file' => $file,
                'ip' => $request->clientIp(),
            ]));

            return self::forbidden();
        }
        if ($self !== null) {
            // Eigener Zugang: nur die eigenen Dateien und das Firmentelefonbuch
            if ($route['mac'] !== null && $route['mac'] !== $self['mac']) {
                $this->warn(t('Telefon {mac} wollte die Datei {file} eines anderen Telefons abrufen ({ip}).', [
                    'mac' => self::formatMac((string) $self['mac']),
                    'file' => $file,
                    'ip' => $request->clientIp(),
                ]));

                return self::forbidden();
            }
            if ($self['enrolled_at'] === null) {
                $this->pdo->prepare('UPDATE phones SET enrolled_at = ? WHERE id = ?')
                    ->execute([gmdate('Y-m-d H:i:s'), (int) $self['id']]);
            }
        } else {
            // Erstzugang: nur Konfigurationen von Telefonen ohne eigenen Zugang, nur solange geöffnet
            // (allgemein oder für dieses eine, gerade zugewiesene Telefon)
            if ($route['type'] === 'common') {
                // Gemeinsame Yealink-Datei ohne Geheimnisse: Das Telefon fragt danach seine eigene ab
                return self::text("#!version:1.0.0.1\n");
            }
            $phoneWindow = $route['type'] === 'config' && $this->phoneEnrollmentOpen((string) $route['mac']);
            if (!$this->enrollmentOpen() && !$phoneWindow) {
                $this->warn(t('Abruf über den geschlossenen Erstzugang von {ip}', ['ip' => $request->clientIp()]));

                return self::unauthorized();
            }
            if ($route['type'] !== 'config') {
                return self::forbidden();
            }
            $stmt = $this->pdo->prepare('SELECT enrolled_at, blocked_at FROM phones WHERE mac = ?');
            $stmt->execute([$route['mac']]);
            $phone = $stmt->fetch();
            if ($phone === false) {
                return self::notFound();
            }
            if ($phone['blocked_at'] !== null) {
                $this->warn(t('Erstzugang für das gesperrte Telefon {mac} abgelehnt ({ip}).', [
                    'mac' => self::formatMac((string) $route['mac']),
                    'ip' => $request->clientIp(),
                ]));

                return self::forbidden();
            }
            $enrolled = $phone['enrolled_at'];
            if ($enrolled !== null) {
                $this->warn(t(
                    'Erstzugang für {mac} abgelehnt: Das Telefon hat schon einen eigenen Zugang ({ip}).',
                    ['mac' => self::formatMac((string) $route['mac']), 'ip' => $request->clientIp()],
                ));

                return self::forbidden();
            }
        }

        $mac = $route['mac'];

        return match ($route['type']) {
            'common' => self::text("#!version:1.0.0.1\n"),
            'phonebook' => match ($route['vendor']) {
                'yealink' => self::xml(Phonebook::yealink(
                    $mac === null ? $this->entries() : $this->personalEntries($mac),
                )),
                'snom' => self::xml(Phonebook::snom(
                    $mac === null ? $this->entries() : [...$this->entries(), ...$this->personalEntries($mac)],
                )),
                default => self::xml(Phonebook::grandstream(
                    $mac === null ? $this->entries() : [...$this->entries(), ...$this->personalEntries($mac)],
                )),
            },
            default => $this->phone((string) $mac, $route['vendor'], $host, $request),
        };
    }

    /**
     * Welche Datei ist gemeint?
     *
     * @return array{type: string, vendor: string, mac: string|null}|null
     *   type: config, phonebook (mac null = Firmentelefonbuch), template oder common
     */
    public static function route(string $file): ?array
    {
        $routes = [
            '/^phonebook-yealink\.xml$/' => ['phonebook', 'yealink'],
            '/^phonebook-snom\.xml$/' => ['phonebook', 'snom'],
            '/^phonebook\.xml$/' => ['phonebook', 'grandstream'],
            '/^phonebook-yealink-([0-9a-f]{12})\.xml$/i' => ['phonebook', 'yealink'],
            '/^phonebook-snom-([0-9a-f]{12})\.xml$/i' => ['phonebook', 'snom'],
            '/^pb-([0-9a-f]{12})\/phonebook\.xml$/i' => ['phonebook', 'grandstream'],
            '/^favorite_setting\.xml$/' => ['template', 'favorite'],
            '/^super_search\.xml$/' => ['template', 'super_search'],
            '/^y0{12}\.cfg$/' => ['common', 'yealink'],
            '/^([0-9a-f]{12})\.cfg$/i' => ['config', 'yealink'],
            '/^snom[^0-9a-f]*([0-9a-f]{12})\.xml$/i' => ['config', 'snom'],
            '/^cfg([0-9a-f]{12})(?:\.xml)?$/i' => ['config', 'grandstream'],
        ];
        foreach ($routes as $pattern => [$type, $vendor]) {
            if (preg_match($pattern, $file, $m)) {
                return ['type' => $type, 'vendor' => $vendor, 'mac' => isset($m[1]) ? strtolower($m[1]) : null];
            }
        }

        return null;
    }

    /**
     * Erzeugte Datei für die Vorschau im Webinterface.
     */
    public function preview(int $phoneId, string $fallbackHost): ?string
    {
        $stmt = $this->pdo->prepare('SELECT mac, vendor FROM phones WHERE id = ?');
        $stmt->execute([$phoneId]);
        $phone = $stmt->fetch();
        if ($phone === false) {
            return null;
        }

        return $this->render((string) $phone['mac'], (string) $phone['vendor'], $this->host($fallbackHost));
    }

    /**
     * Telefone, die Dateien abgerufen haben, aber nicht angelegt sind (neueste zuerst).
     *
     * @return list<array<string, mixed>>
     */
    public function discoveries(): array
    {
        return $this->pdo->query(
            'SELECT d.* FROM phone_discoveries d LEFT JOIN phones p ON p.mac = d.mac'
            . ' WHERE p.id IS NULL ORDER BY d.last_seen_at DESC LIMIT 100',
        )->fetchAll();
    }

    /**
     * Ein erkanntes Telefon wurde angelegt: Es darf den Erstzugang für sich
     * allein eine Zeit lang nutzen, damit es ohne Öffnen für alle seine
     * Konfiguration bekommt. Nur für Telefone, die schon einmal abgerufen haben.
     *
     * @return bool true, wenn das Telefon als neues Telefon erkannt war
     */
    public function grantDiscoveredEnrollment(int $phoneId, string $mac, int $hours = self::ENROLLMENT_HOURS): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM phone_discoveries WHERE mac = ?');
        $stmt->execute([strtolower($mac)]);
        if ($stmt->fetchColumn() === false) {
            return false;
        }
        $this->pdo->prepare('UPDATE phones SET enroll_until = ? WHERE id = ? AND enrolled_at IS NULL')
            ->execute([gmdate('Y-m-d H:i:s', time() + $hours * 3600), $phoneId]);

        return true;
    }

    /** Darf dieses Telefon gerade den Erstzugang nutzen (nach Zuweisung als neues Telefon)? */
    private function phoneEnrollmentOpen(string $mac): bool
    {
        $stmt = $this->pdo->prepare('SELECT enroll_until FROM phones WHERE mac = ? AND enrolled_at IS NULL');
        $stmt->execute([$mac]);
        $until = $stmt->fetchColumn();

        return is_string($until) && $until > gmdate('Y-m-d H:i:s');
    }

    public function dismissDiscovery(string $mac): void
    {
        $this->pdo->prepare('DELETE FROM phone_discoveries WHERE mac = ?')->execute([strtolower($mac)]);
    }

    /**
     * Modell aus der Kennung (User-Agent), mit der das Telefon abruft.
     */
    public static function modelFromUserAgent(string $userAgent): string
    {
        $patterns = [
            '/Yealink\s+(?:SIP[- ])?(?:VP-?)?([A-Z]+[0-9]+[A-Z0-9]*)/i',
            '/snom[ -]?([A-Z]?[0-9]{3,4}[A-Z]*)/i',
            '/Grandstream\s+Model\s+HW\s+([A-Z]+[0-9]+[A-Z0-9]*)/i',
            '/\b((?:GXP|GRP|GXV|WP|HT|DP)[0-9]{3,4}[A-Z]*)\b/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $userAgent, $m)) {
                return strtoupper($m[1]);
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $phone mit id und prov_secret
     */
    private function ensureSecret(array $phone): string
    {
        $secret = (string) $phone['prov_secret'];
        if ($secret === '') {
            $secret = SecretGenerator::generate(20);
            $this->pdo->prepare("UPDATE phones SET prov_secret = ? WHERE id = ? AND prov_secret = ''")
                ->execute([$secret, (int) $phone['id']]);
            // Gleichzeitiger Abruf: das gespeicherte Passwort gilt
            $stmt = $this->pdo->prepare('SELECT prov_secret FROM phones WHERE id = ?');
            $stmt->execute([(int) $phone['id']]);
            $secret = (string) $stmt->fetchColumn();
        }

        return $secret;
    }

    /**
     * @return array<string, mixed>|null Telefon, wenn MAC und Passwort stimmen
     */
    private function authenticatePhone(string $username, string $password): ?array
    {
        $mac = strtolower((string) preg_replace('/[^0-9A-Fa-f]/', '', $username));
        if (strlen($mac) !== 12 || $password === '') {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id, mac, prov_secret, enrolled_at, blocked_at FROM phones WHERE mac = ?');
        $stmt->execute([$mac]);
        $phone = $stmt->fetch();
        if ($phone === false || (string) $phone['prov_secret'] === '') {
            return null;
        }

        return hash_equals((string) $phone['prov_secret'], $password) ? $phone : null;
    }

    /**
     * Schlüssel für die Telefonbuch-Adressen eines Telefons. Er wird aus dem
     * Provisionierungs-Passwort abgeleitet, taugt aber nicht für die
     * Konfiguration. Steht er im Access-Log, bleiben die SIP-Passwörter geschützt.
     */
    public static function phonebookToken(string $mac, string $secret): string
    {
        return substr(hash_hmac('sha256', 'phonebook:' . strtolower($mac), $secret), 0, 32);
    }

    /**
     * @return array<string, mixed>|null Telefon, wenn der Telefonbuch-Schlüssel stimmt
     */
    private function authenticatePhonebookToken(string $mac, string $token): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, mac, prov_secret, enrolled_at, blocked_at FROM phones WHERE mac = ?');
        $stmt->execute([strtolower($mac)]);
        $phone = $stmt->fetch();
        if ($phone === false || (string) $phone['prov_secret'] === '') {
            return null;
        }

        return hash_equals(self::phonebookToken((string) $phone['mac'], (string) $phone['prov_secret']), $token)
            ? $phone
            : null;
    }

    private function isSharedAccess(string $username, string $password): bool
    {
        $expectedUser = $this->settings->get('provisioning_username');
        $expectedPassword = $this->settings->get('provisioning_password');

        return $expectedUser !== '' && $expectedPassword !== ''
            && hash_equals($expectedUser, $username) && hash_equals($expectedPassword, $password);
    }

    private function discover(?string $mac, string $vendor, Request $request): void
    {
        if ($mac === null) {
            return;
        }
        $known = $this->pdo->prepare('SELECT 1 FROM phones WHERE mac = ?');
        $known->execute([$mac]);
        if ($known->fetchColumn() !== false) {
            return;
        }
        $userAgent = mb_substr((string) ($request->header('User-Agent') ?? ''), 0, 255);
        $now = gmdate('Y-m-d H:i:s');
        $credentials = $request->basicAuth();
        $access = match (true) {
            $credentials === null => 'none',
            $this->isSharedAccess($credentials[0], $credentials[1]) => 'shared',
            default => 'wrong',
        };
        $update = $this->pdo->prepare(
            'UPDATE phone_discoveries SET vendor = ?, ip = ?, user_agent = ?, access = ?, requests = requests + 1,'
            . ' last_seen_at = ?, model = IF(? <> \'\', ?, model) WHERE mac = ?',
        );
        $model = self::modelFromUserAgent($userAgent);
        $update->execute([$vendor, $request->clientIp(), $userAgent, $access, $now, $model, $model, $mac]);
        if ($update->rowCount() > 0) {
            return;
        }
        $exists = $this->pdo->prepare('SELECT 1 FROM phone_discoveries WHERE mac = ?');
        $exists->execute([$mac]);
        if ($exists->fetchColumn() !== false) {
            return;
        }
        if ((int) $this->pdo->query('SELECT COUNT(*) FROM phone_discoveries')->fetchColumn() >= self::MAX_DISCOVERIES) {
            // Älteste vergessen, damit neue Telefone sichtbar bleiben
            $this->pdo->exec('DELETE FROM phone_discoveries ORDER BY last_seen_at LIMIT 50');
        }
        $insert = $this->pdo->prepare(
            'INSERT IGNORE INTO phone_discoveries'
            . ' (mac, vendor, model, ip, user_agent, access, first_seen_at, last_seen_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        );
        $insert->execute([$mac, $vendor, $model, $request->clientIp(), $userAgent, $access, $now, $now]);
        if ($insert->rowCount() > 0) {
            $this->events->record(Severity::Info, t('Provisionierung'), 'TX9-5012', t(
                'Neues Telefon gefunden: {device} {mac} ({ip}). '
                    . 'Unter Telefone > Neue Telefone einer Nebenstelle zuweisen.',
                [
                    'device' => trim(ucfirst($vendor) . ' ' . $model),
                    'mac' => self::formatMac($mac),
                    'ip' => $request->clientIp(),
                ],
            ));
        }
    }

    private function phone(string $mac, string $vendor, string $host, Request $request): Response
    {
        $content = $this->render($mac, $vendor, $host);
        if ($content === null) {
            return self::notFound();
        }
        $this->pdo->prepare('UPDATE phones SET last_provisioned_at = ?, last_provisioned_ip = ? WHERE mac = ?')
            ->execute([gmdate('Y-m-d H:i:s'), $request->clientIp(), $mac]);

        return $vendor === 'yealink' ? self::text($content) : self::xml($content);
    }

    /** Codecs je Gerätetyp (Einstellungen > Codecs) */
    public function codecs(): Codecs
    {
        return Codecs::fromSettings($this->settings->all());
    }

    private function render(string $mac, string $vendor, string $host): ?string
    {
        if ($vendor === 'generic') {
            return null; // Telefone anderer Marken werden von Hand eingerichtet
        }
        $stmt = $this->pdo->prepare(
            'SELECT p.*, e.number, e.display_name, e.sip_username, e.sip_secret, e.enabled AS ext_enabled,'
            . ' e.codecs AS ext_codecs'
            . ' FROM phones p LEFT JOIN extensions e ON e.id = p.extension_id WHERE p.mac = ? AND p.vendor = ?',
        );
        $stmt->execute([$mac, $vendor]);
        $phone = $stmt->fetch();
        if ($phone === false) {
            return null;
        }
        $secret = $this->ensureSecret($phone);
        $keys = array_values(array_filter(explode(',', (string) $phone['blf_keys'])));
        $names = [];
        if ($keys !== []) {
            $in = implode(',', array_fill(0, count($keys), '?'));
            $lookup = $this->pdo->prepare("SELECT number, display_name FROM extensions WHERE number IN ({$in})");
            $lookup->execute($keys);
            $names = $lookup->fetchAll(PDO::FETCH_KEY_PAIR);
        }
        $codes = FeatureCodes::fromSettings($this->settings->all());
        [$sipPort, $sipTlsPort] = $this->sipPorts();
        $config = new PhoneConfig(
            mac: $mac,
            host: $host,
            transport: (string) $phone['transport'],
            number: (string) ($phone['number'] ?? ''),
            displayName: (string) ($phone['display_name'] ?? ''),
            username: (int) ($phone['ext_enabled'] ?? 0) === 1 ? (string) $phone['sip_username'] : '',
            secret: (int) ($phone['ext_enabled'] ?? 0) === 1 ? (string) $phone['sip_secret'] : '',
            keys: array_map(static fn (string $k): array => [$k, (string) ($names[$k] ?? $k)], $keys),
            // Telefonbücher mit Schlüssel im Pfad: Yealink V81 nutzt Benutzer:Passwort in der URL nicht
            phonebookBase: 'https://' . $host . '/provision/t/' . $mac . '/'
                . self::phonebookToken($mac, $secret) . '/',
            provisioningHost: $host,
            voicemailCode: $codes->get(FeatureCodes::VOICEMAIL),
            pickupCode: $codes->get(FeatureCodes::PICKUP),
            directedPickupCode: $codes->get(FeatureCodes::DIRECTED_PICKUP),
            provisioningSecret: $secret,
            adminPassword: $this->adminPassword(),
            sipPort: $sipPort,
            sipTlsPort: $sipTlsPort,
            multicast: $this->multicastChannels((int) ($phone['extension_id'] ?? 0)),
            backupHost: $this->meshBackupHost(),
            codecs: $this->codecs()->desk(['codecs' => $phone['ext_codecs'] ?? null]),
        );

        return match ($vendor) {
            'snom' => $config->snom(),
            'grandstream' => $config->grandstream(),
            default => $config->yealink(),
        };
    }

    /**
     * Multicast-Kanäle der Durchsage-Gruppen, in denen die Nebenstelle Mitglied ist.
     *
     * @return list<array{address: string, port: int, label: string, codec: string, priority: int}>
     */
    private function multicastChannels(int $extensionId): array
    {
        if ($extensionId <= 0) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT g.* FROM paging_groups g JOIN paging_group_members m ON m.paging_group_id = g.id'
            . ' WHERE m.extension_id = ? AND g.mode = ? ORDER BY g.priority, g.id',
        );
        $stmt->execute([$extensionId, Paging::MULTICAST]);
        $groups = array_map(
            static fn (array $g): array => $g + ['members' => [$extensionId]],
            $stmt->fetchAll(),
        );

        return PagingGenerator::listenChannels($groups, $extensionId);
    }

    /**
     * Firmentelefonbuch und Nebenstellen.
     *
     * @return list<array{name: string, numbers: array<string, string>}>
     */
    private function entries(): array
    {
        $entries = [];
        foreach (
            $this->pdo->query(
                'SELECT number, display_name FROM extensions WHERE enabled = 1 ORDER BY number',
            ) as $e
        ) {
            $entries[] = ['name' => (string) $e['display_name'], 'numbers' => ['work' => (string) $e['number']]];
        }
        $contacts = $this->pdo->query(
            'SELECT * FROM contacts WHERE owner_user_id IS NULL ORDER BY last_name, first_name LIMIT 5000',
        );

        return [...$entries, ...self::contactEntries($contacts->fetchAll())];
    }

    /**
     * Persönliche Kontakte des Kontos, dem die Nebenstelle des Telefons gehört.
     * Unbekanntes Telefon oder Nebenstelle ohne Konto: leeres Telefonbuch.
     *
     * @return list<array{name: string, numbers: array<string, string>}>
     */
    private function personalEntries(string $mac): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.* FROM phones p JOIN extensions e ON e.id = p.extension_id'
            . ' JOIN contacts c ON c.owner_user_id = e.user_id'
            . ' WHERE p.mac = ? ORDER BY c.last_name, c.first_name LIMIT 2000',
        );
        $stmt->execute([strtolower($mac)]);

        return self::contactEntries($stmt->fetchAll());
    }

    /**
     * @param list<array<string, mixed>> $contacts
     * @return list<array{name: string, numbers: array<string, string>}>
     */
    private static function contactEntries(array $contacts): array
    {
        $entries = [];
        foreach ($contacts as $c) {
            $numbers = array_filter([
                'work' => (string) $c['phone_business'],
                'mobile' => (string) $c['phone_mobile'],
                'other' => (string) $c['phone_other'],
            ]);
            if ($numbers === []) {
                continue;
            }
            $name = ContactsModule::displayName($c);
            if ($c['company'] !== '' && $name !== $c['company']) {
                $name .= ' (' . $c['company'] . ')';
            }
            $entries[] = ['name' => $name, 'numbers' => $numbers];
        }

        return $entries;
    }

    /**
     * Eingestellte SIP-Ports (Einstellungen > Netzwerk).
     *
     * @return array{0: int, 1: int} SIP (UDP und TCP), SIP über TLS
     */
    /**
     * Adresse des Ausweich-Knotens im Knotenverbund (B-SW-02), leer = keiner.
     * Die Geräte melden sich dort mit denselben Zugangsdaten und Ports an.
     */
    public function meshBackupHost(): string
    {
        $mesh = MeshSettings::fromSettings($this->settings->all());
        if (!$mesh->enabled || $mesh->backupNode === '') {
            return '';
        }
        $stmt = $this->pdo->prepare('SELECT sip_host FROM mesh_nodes WHERE node_id = ?');
        $stmt->execute([$mesh->backupNode]);
        $host = (string) $stmt->fetchColumn();

        return preg_match('/^[A-Za-z0-9.:-]{1,253}$/', $host) === 1 ? $host : '';
    }

    public function sipPorts(): array
    {
        return NetworkSettings::sipPorts($this->settings->all());
    }

    public function host(string $fallback = ''): string
    {
        $host = trim($this->settings->get('fqdn'));
        if ($host === '') {
            $host = trim($this->settings->get('public_ip'));
        }
        if ($host === '') {
            $host = (string) preg_replace('/:\d+$/', '', $fallback);
        }

        return preg_match('/^[A-Za-z0-9.:\[\]-]{1,253}$/', $host) ? $host : 'localhost';
    }

    private function warn(string $message): void
    {
        $this->events->record(Severity::Warning, t('Provisionierung'), 'TX9-5011', $message);
    }

    private static function formatMac(string $mac): string
    {
        return strtoupper(implode(':', str_split($mac, 2)));
    }

    private static function unauthorized(): Response
    {
        return new Response('Unauthorized', 401, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'WWW-Authenticate' => 'Basic realm="TX9 Provisioning"',
        ]);
    }

    private static function forbidden(): Response
    {
        return new Response('Forbidden', 403, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    private static function notFound(): Response
    {
        return new Response('Not found', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    private static function text(string $content): Response
    {
        return new Response(
            $content,
            200,
            ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store'],
        );
    }

    private static function xml(string $content): Response
    {
        return new Response(
            $content,
            200,
            ['Content-Type' => 'application/xml; charset=utf-8', 'Cache-Control' => 'no-store'],
        );
    }
}
