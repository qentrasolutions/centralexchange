<?php

declare(strict_types=1);

namespace Cenx\Provisioning;

use Cenx\Admin\Modules\ContactsModule;
use Cenx\Event\EventLog;
use Cenx\Event\Severity;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Settings\SettingsRepository;
use Cenx\Telephony\FeatureCodes;
use Cenx\Telephony\SecretGenerator;
use PDO;

/**
 * Provisionierung von Tischtelefonen per HTTPS (F-END-02). Telefone melden
 * sich mit einem gemeinsamen Zugang (HTTP Basic Auth) an, den die Anlage
 * beim ersten Aufruf erzeugt; ohne ihn gibt es keine Zugangsdaten.
 *
 *   /provision/<mac>.cfg          Yealink
 *   /provision/snom<mac>.xml      Snom
 *   /provision/cfg<mac>.xml       Grandstream
 *   /provision/phonebook-yealink.xml, phonebook-snom.xml, phonebook.xml (Grandstream)
 *                                 Firmentelefonbuch und Nebenstellen
 *   /provision/phonebook-yealink-<mac>.xml   persönliches Telefonbuch (Yealink, zweites Telefonbuch)
 *   /provision/phonebook-snom-<mac>.xml      Firma und persönlich (Snom kennt nur eines)
 *   /provision/pb-<mac>/phonebook.xml        Firma und persönlich (Grandstream)
 *
 * Persönlich heißt: die Kontakte des Kontos, dem die Nebenstelle des Telefons
 * gehört (extensions.user_id).
 */
final class Provisioning
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly EventLog $events,
    ) {
    }

    /**
     * Zugang und Adresse für die Anzeige im Webinterface.
     *
     * @return array{url: string, username: string, password: string, host: string}
     */
    public function access(string $fallbackHost = ''): array
    {
        $username = $this->settings->get('provisioning_username');
        $password = $this->settings->get('provisioning_password');
        if ($username === '' || $password === '') {
            $username = 'cenx' . strtolower(substr(SecretGenerator::generate(16), 0, 8));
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
        ];
    }

    public function serve(Request $request): Response
    {
        $access = $this->access((string) ($request->header('Host') ?? ''));
        $credentials = $request->basicAuth();
        if (
            $credentials === null
            || !hash_equals($access['username'], $credentials[0])
            || !hash_equals($access['password'], $credentials[1])
        ) {
            if ($credentials !== null) {
                $this->events->record(Severity::Warning, t('Provisionierung'), 'CENX-5001', t(
                    'Abruf mit falschem Zugang von {ip}',
                    ['ip' => $request->clientIp()],
                ));
            }

            return new Response('Unauthorized', 401, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'WWW-Authenticate' => 'Basic realm="CENX Provisioning"',
            ]);
        }

        $file = substr($request->path, strlen('/provision/'));
        $host = $access['host'];

        return match (true) {
            $file === 'phonebook-yealink.xml' => self::xml(Phonebook::yealink($this->entries())),
            $file === 'phonebook-snom.xml' => self::xml(Phonebook::snom($this->entries())),
            $file === 'phonebook.xml' => self::xml(Phonebook::grandstream($this->entries())),
            (bool) preg_match('/^phonebook-yealink-([0-9a-f]{12})\.xml$/i', $file, $m)
                => self::xml(Phonebook::yealink($this->personalEntries($m[1]))),
            (bool) preg_match('/^phonebook-snom-([0-9a-f]{12})\.xml$/i', $file, $m)
                => self::xml(Phonebook::snom([...$this->entries(), ...$this->personalEntries($m[1])])),
            (bool) preg_match('/^pb-([0-9a-f]{12})\/phonebook\.xml$/i', $file, $m)
                => self::xml(Phonebook::grandstream([...$this->entries(), ...$this->personalEntries($m[1])])),
            (bool) preg_match('/^y0{12}\.cfg$/', $file) => self::text("#!version:1.0.0.1\n"),
            (bool) preg_match('/^([0-9a-f]{12})\.cfg$/i', $file, $m) => $this->phone(
                $m[1],
                'yealink',
                $host,
                $access,
                $request,
            ),
            (bool) preg_match('/^snom[^0-9a-f]*([0-9a-f]{12})\.xml$/i', $file, $m)
                => $this->phone($m[1], 'snom', $host, $access, $request),
            (bool) preg_match('/^cfg([0-9a-f]{12})(\.xml)?$/i', $file, $m)
                => $this->phone($m[1], 'grandstream', $host, $access, $request),
            default => new Response('Not found', 404, ['Content-Type' => 'text/plain; charset=utf-8']),
        };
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
        $access = $this->access($fallbackHost);

        return $this->render((string) $phone['mac'], (string) $phone['vendor'], $access['host'], $access);
    }

    /**
     * @param array{url: string, username: string, password: string, host: string} $access
     */
    private function phone(string $mac, string $vendor, string $host, array $access, Request $request): Response
    {
        $mac = strtolower($mac);
        $content = $this->render($mac, $vendor, $host, $access);
        if ($content === null) {
            return new Response('Not found', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $this->pdo->prepare('UPDATE phones SET last_provisioned_at = ?, last_provisioned_ip = ? WHERE mac = ?')
            ->execute([gmdate('Y-m-d H:i:s'), $request->clientIp(), $mac]);

        return $vendor === 'yealink' ? self::text($content) : self::xml($content);
    }

    /**
     * @param array{url: string, username: string, password: string, host: string} $access
     */
    private function render(string $mac, string $vendor, string $host, array $access): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, e.number, e.display_name, e.sip_username, e.sip_secret, e.enabled AS ext_enabled'
            . ' FROM phones p LEFT JOIN extensions e ON e.id = p.extension_id WHERE p.mac = ? AND p.vendor = ?',
        );
        $stmt->execute([$mac, $vendor]);
        $phone = $stmt->fetch();
        if ($phone === false) {
            return null;
        }
        $keys = array_values(array_filter(explode(',', (string) $phone['blf_keys'])));
        $names = [];
        if ($keys !== []) {
            $in = implode(',', array_fill(0, count($keys), '?'));
            $lookup = $this->pdo->prepare("SELECT number, display_name FROM extensions WHERE number IN ({$in})");
            $lookup->execute($keys);
            $names = $lookup->fetchAll(PDO::FETCH_KEY_PAIR);
        }
        $codes = FeatureCodes::fromSettings($this->settings->all());
        $config = new PhoneConfig(
            mac: $mac,
            host: $host,
            transport: (string) $phone['transport'],
            number: (string) ($phone['number'] ?? ''),
            displayName: (string) ($phone['display_name'] ?? ''),
            username: (int) ($phone['ext_enabled'] ?? 0) === 1 ? (string) $phone['sip_username'] : '',
            secret: (int) ($phone['ext_enabled'] ?? 0) === 1 ? (string) $phone['sip_secret'] : '',
            keys: array_map(static fn (string $k): array => [$k, (string) ($names[$k] ?? $k)], $keys),
            phonebookBase: 'https://' . rawurlencode($access['username']) . ':' . rawurlencode($access['password'])
                . '@' . $host . '/provision/',
            provisioningHost: $host,
            voicemailCode: $codes->get(FeatureCodes::VOICEMAIL),
            pickupCode: $codes->get(FeatureCodes::PICKUP),
            directedPickupCode: $codes->get(FeatureCodes::DIRECTED_PICKUP),
        );

        return match ($vendor) {
            'snom' => $config->snom(),
            'grandstream' => $config->grandstream(),
            default => $config->yealink(),
        };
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

    private function host(string $fallback): string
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
