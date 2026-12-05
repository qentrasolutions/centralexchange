<?php

declare(strict_types=1);

namespace Cenx\Mesh;

use Cenx\Asterisk\ConfigGenerator;
use Cenx\Event\EventLog;
use Cenx\Event\Severity;
use Cenx\Pbx\PbxEngine;
use Cenx\Settings\SettingsRepository;
use Cenx\Telephony\MobileDevices;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Knotenverbund (Lastenheft M-KNO, B-SW-01/02): Herzschlag, Routing-Meldungen,
 * Wege in die Asterisk-Datenbank, Abgleich der Stammdaten, Ausweich-Konten.
 *
 * Ablauf je Herzschlag (tick, Dienst `bin/cenx mesh:run`):
 *  1. lokale Änderungen an Stammdaten erkennen (Replicator::scan)
 *  2. allen bekannten Knoten und den Standortverbindungen „Knotenverbund“ die
 *     eigene Routing-Meldung schicken; die Antwort ist deren Meldung
 *  3. Wege neu berechnen (RouteTable), Zustand in mesh_nodes schreiben,
 *     Ereignisse bei Ausfall und Rückkehr
 *  4. Nummernbereiche in die AstDB (Familie cenxroute) schreiben: Wert ist der
 *     PJSIP-Endpunkt des nächsten Knotens, "down" für bekannte, aber nicht
 *     erreichbare Bereiche, "local:<Endpunkt>" für Gäste auf diesem Knoten.
 *     Der Wählplan liest das bei jedem Anruf, ohne Neuladen.
 *  5. bei abweichender Prüfsumme die neueren Stammdaten vom Nachbarn holen
 *
 * Die Gegenrichtung (handleHello) läuft im Webinterface unter /mesh/v1/hello.
 */
final class MeshService
{
    public const ASTDB_FAMILY = 'cenxroute';
    /** Ereignis-Quelle im Protokoll */
    private const SOURCE = 'Knotenverbund';

    private string $boot;
    private int $seq = 0;
    /** @var array<string, string>|null zuletzt in die AstDB geschriebene Wege */
    private ?array $written = null;

    /**
     * @param (callable(): void)|null $applyConfig Asterisk-Konfiguration neu erzeugen (nur bei Änderungen)
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly PbxEngine $engine,
        private readonly EventLog $events,
        private readonly MeshTransport $transport,
        private $applyConfig = null,
        private readonly bool $tlsAvailable = false,
    ) {
        $this->boot = bin2hex(random_bytes(6));
    }

    public function config(): MeshSettings
    {
        return MeshSettings::fromSettings($this->settings->all());
    }

    // ================================================================= Empfang

    /**
     * Routing-Meldung eines anderen Knotens annehmen und mit der eigenen antworten.
     *
     * @throws RuntimeException wenn die Meldung nicht angenommen wird
     */
    public function handleHello(string $body): string
    {
        $config = $this->config();
        if (!$config->enabled) {
            throw new RuntimeException('Knotenverbund ist ausgeschaltet.');
        }
        $payload = Envelope::open($body, $config->key);
        $from = $this->acceptAnnouncement($config, $payload);

        return $this->seal($config, $this->announcement($config, $from));
    }

    /**
     * Abgleich: der Anfragende schickt seine Versionen, wir antworten mit dem,
     * was bei ihm fehlt oder älter ist.
     */
    public function handlePull(string $body): string
    {
        $config = $this->config();
        if (!$config->enabled) {
            throw new RuntimeException('Knotenverbund ist ausgeschaltet.');
        }
        $payload = Envelope::open($body, $config->key);
        $dataset = (string) ($payload['dataset'] ?? '');
        if (($payload['type'] ?? '') !== 'pull' || !$config->syncs($dataset)) {
            throw new RuntimeException('Datensatz wird nicht abgeglichen.');
        }
        $replicator = new Replicator($this->pdo, $this->settings, $config->nodeId);
        $replicator->scan($dataset);
        $versions = is_array($payload['versions'] ?? null) ? $payload['versions'] : [];

        return $this->seal($config, [
            'type' => 'records',
            'from' => $config->nodeId,
            'dataset' => $dataset,
            'records' => $replicator->newerThan($dataset, $versions),
        ]);
    }

    // ================================================================== Dienst

    /**
     * Ein Herzschlag. Gibt eine kurze Zusammenfassung für das Protokoll zurück.
     */
    public function tick(): string
    {
        $config = $this->config();
        $this->settings->set('mesh_last_tick', gmdate('Y-m-d H:i:s'));
        if (!$config->enabled) {
            $this->clearRoutes();

            return 'Knotenverbund ausgeschaltet.';
        }
        $replicator = new Replicator($this->pdo, $this->settings, $config->nodeId);
        foreach ($config->datasets as $dataset) {
            $replicator->scan($dataset);
        }

        // --- Meldungen austauschen
        $targets = $this->targets($config);
        $requests = [];
        foreach ($targets as $id => $target) {
            $requests[$id] = [
                'url' => $target['url'] . '/mesh/v1/hello',
                'body' => $this->seal($config, $this->announcement($config, $target['node'])),
            ];
        }
        $responses = $requests === [] ? [] : $this->transport->send($requests, max(2, intdiv($config->interval, 2)));
        $heard = [];
        foreach ($targets as $id => $target) {
            $response = $responses[$id] ?? null;
            $node = $target['node'];
            if ($response === null || $response['status'] !== 200) {
                if ($node !== null) {
                    $this->recordLoss($node, true);
                }
                continue;
            }
            try {
                $payload = Envelope::open($response['body'], $config->key);
                $from = $this->acceptAnnouncement($config, $payload);
            } catch (Throwable $e) {
                $this->events->record(
                    Severity::Warning,
                    self::SOURCE,
                    'CENX-7005',
                    'Antwort von ' . $target['url'] . ' abgelehnt: ' . $e->getMessage(),
                );
                continue;
            }
            $heard[$from] = true;
            $this->recordLoss($from, false, $response['ms']);
            if ($target['link'] !== null) {
                $this->rememberLink($target['link'], $from);
                $this->pdo->prepare('UPDATE mesh_nodes SET link_cost = ? WHERE node_id = ?')
                    ->execute([$target['cost'], $from]);
            }
        }

        // --- Wege berechnen und schreiben
        $table = $this->updateTable($config);
        $this->refreshLocalGuests($config, $table);
        $this->writeRoutes($config, $table);
        $this->syncConfiguration($config);

        // --- Stammdaten abgleichen
        $synced = $this->pullFromNeighbors($config, $replicator);

        $reachable = count($table);

        return sprintf(
            '%d Knoten erreichbar, %d Nachbar(n) geantwortet%s.',
            $reachable,
            count($heard),
            $synced > 0 ? ", {$synced} Datensatz/Datensätze übernommen" : '',
        );
    }

    /**
     * Alle Wege aus der AstDB entfernen (Verbund ausgeschaltet).
     */
    public function clearRoutes(): void
    {
        $state = $this->state();
        $keys = array_keys($this->written ?? $state['astdb'] ?? []);
        foreach ($keys as $key) {
            try {
                $this->engine->databaseDelete(self::ASTDB_FAMILY, (string) $key);
            } catch (Throwable) {
                return;
            }
        }
        if ($keys !== []) {
            $this->written = [];
            $state['astdb'] = [];
            $this->saveState($state);
        }
    }

    // ======================================================== Routing-Meldung

    /**
     * Eigene Routing-Meldung; an den Ausweich-Knoten zusätzlich die Zugänge der Geräte.
     *
     * @return array<string, mixed>
     */
    public function announcement(MeshSettings $config, ?string $to): array
    {
        $this->seq = max($this->seq + 1, Replicator::now());
        $table = [];
        $rows = $this->pdo->query('SELECT * FROM mesh_nodes WHERE reachable = 1 ORDER BY node_id')->fetchAll();
        foreach ($rows as $row) {
            $path = array_values(array_filter(explode(',', (string) $row['path'])));
            if ($path === [] || $row['node_id'] === $config->nodeId) {
                continue;
            }
            $table[(string) $row['node_id']] = [
                'via' => (string) $row['via'],
                'path' => $path,
                'cost' => (int) $row['cost'],
                'hops' => (int) $row['hops'],
                'info' => self::nodeInfo($row),
            ];
        }
        $replicator = new Replicator($this->pdo, $this->settings, $config->nodeId);
        $digests = [];
        foreach ($config->datasets as $dataset) {
            $digests[$dataset] = $replicator->digest($dataset);
        }
        $payload = [
            'type' => 'hello',
            'from' => $config->nodeId,
            'to' => $to,
            'boot' => $this->boot,
            'seq' => $this->seq,
            'routes' => RouteTable::advertise($config->nodeId, $this->selfInfo($config), $table),
            'datasets' => $digests,
        ];
        if ($to !== null && $to === $config->backupNode) {
            $payload['standby'] = $this->standbyAccounts();
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function selfInfo(MeshSettings $config): array
    {
        $guests = json_decode($this->settings->get('mesh_local_guests', '[]'), true);

        return [
            'name' => $config->name !== '' ? $config->name : $config->nodeId,
            'ranges' => $config->ranges,
            'guests' => is_array($guests) ? array_map('strval', array_keys($guests)) : [],
            'sip' => ['host' => $config->address, 'port' => $config->sipPort, 'transport' => $config->transport],
            'api' => $config->apiUrl,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function nodeInfo(array $row): array
    {
        $guests = json_decode((string) ($row['guests'] ?? '[]'), true);

        return [
            'name' => (string) $row['name'],
            'ranges' => array_values(array_filter(explode(',', (string) $row['ranges']))),
            'guests' => is_array($guests) ? array_values($guests) : [],
            'sip' => [
                'host' => (string) $row['sip_host'],
                'port' => (int) $row['sip_port'],
                'transport' => (string) $row['sip_transport'],
            ],
            'api' => (string) $row['api_url'],
        ];
    }

    /**
     * Meldung prüfen und den Absender als direkten Nachbarn eintragen.
     *
     * @param array<string, mixed> $payload
     * @return string Kennung des Absenders
     */
    private function acceptAnnouncement(MeshSettings $config, array $payload): string
    {
        $from = (string) ($payload['from'] ?? '');
        if (($payload['type'] ?? '') !== 'hello' || !MeshSettings::validNodeId($from)) {
            throw new RuntimeException('Ungültige Routing-Meldung.');
        }
        if ($from === $config->nodeId) {
            throw new RuntimeException('Meldung mit der eigenen Knotenkennung ' . $from
                . ' (zwei Knoten mit gleicher Kennung oder Verbindung zu sich selbst).');
        }
        $boot = substr((string) ($payload['boot'] ?? ''), 0, 32);
        $seq = (int) ($payload['seq'] ?? 0);
        $stmt = $this->pdo->prepare('SELECT boot, seq FROM mesh_nodes WHERE node_id = ?');
        $stmt->execute([$from]);
        $known = $stmt->fetch();
        if ($known !== false && $known['boot'] === $boot && $seq <= (int) $known['seq']) {
            throw new RuntimeException('Meldung wurde schon einmal empfangen.');
        }
        $routes = is_array($payload['routes'] ?? null) ? array_values($payload['routes']) : [];
        $self = null;
        foreach ($routes as $route) {
            if (is_array($route) && ($route['node'] ?? null) === $from) {
                $self = $route;
                break;
            }
        }
        $info = is_array($self['info'] ?? null) ? $self['info'] : [];
        $clean = self::cleanInfo($info);
        $now = gmdate('Y-m-d H:i:s');
        $this->pdo->prepare(
            'INSERT INTO mesh_nodes (node_id, name, api_url, sip_host, sip_port, sip_transport, ranges, guests,'
                . ' direct, announcement, boot, seq, last_heard, last_seen)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?)'
                . ' ON DUPLICATE KEY UPDATE name = VALUES(name), api_url = VALUES(api_url),'
                . ' sip_host = VALUES(sip_host), sip_port = VALUES(sip_port), sip_transport = VALUES(sip_transport),'
                . ' ranges = VALUES(ranges), guests = VALUES(guests), direct = 1,'
                . ' announcement = VALUES(announcement), boot = VALUES(boot), seq = VALUES(seq),'
                . ' last_heard = VALUES(last_heard), last_seen = VALUES(last_seen)',
        )->execute([
            $from,
            $clean['name'],
            $clean['api'],
            $clean['sip']['host'],
            $clean['sip']['port'],
            $clean['sip']['transport'],
            implode(',', $clean['ranges']),
            json_encode($clean['guests']),
            json_encode([
                'routes' => $routes,
                'datasets' => is_array($payload['datasets'] ?? null) ? $payload['datasets'] : [],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $boot,
            $seq,
            $now,
            $now,
        ]);
        if (array_key_exists('standby', $payload) && ($payload['to'] ?? null) === $config->nodeId) {
            $this->storeGuests($from, is_array($payload['standby']) ? $payload['standby'] : []);
        }

        return $from;
    }

    /**
     * Angaben eines Knotens prüfen, bevor sie in Datenbank und Konfiguration landen.
     *
     * @param array<string, mixed> $info
     * @return array{name: string, ranges: list<string>, guests: list<string>,
     *               sip: array{host: string, port: int, transport: string}, api: string}
     */
    public static function cleanInfo(array $info): array
    {
        $sip = is_array($info['sip'] ?? null) ? $info['sip'] : [];
        $host = (string) ($sip['host'] ?? '');
        if (!preg_match('/^[A-Za-z0-9.:-]{1,253}$/', $host)) {
            $host = '';
        }
        $port = (int) ($sip['port'] ?? 5060);
        $api = (string) ($info['api'] ?? '');
        if (!preg_match('#^https?://[A-Za-z0-9.\[\]:-]+(/[A-Za-z0-9._/-]*)?$#', $api)) {
            $api = '';
        }
        $ranges = is_array($info['ranges'] ?? null)
            ? MeshSettings::parseRanges(implode(',', array_filter($info['ranges'], 'is_string')), false)
            : [];
        $guests = [];
        foreach (is_array($info['guests'] ?? null) ? $info['guests'] : [] as $number) {
            if (is_scalar($number) && preg_match('/^[0-9]{2,16}$/', (string) $number)) {
                $guests[] = (string) $number;
            }
        }

        return [
            'name' => mb_substr(self::text((string) ($info['name'] ?? '')), 0, 64),
            'ranges' => array_slice($ranges, 0, 20),
            'guests' => array_slice(array_values(array_unique($guests)), 0, 500),
            'sip' => [
                'host' => $host,
                'port' => $port >= 1 && $port <= 65535 ? $port : 5060,
                'transport' => in_array($sip['transport'] ?? '', ['udp', 'tcp', 'tls'], true)
                    ? (string) $sip['transport'] : 'udp',
            ],
            'api' => rtrim($api, '/'),
        ];
    }

    // =========================================================== Nachbarn

    /**
     * Wen wir in diesem Herzschlag anschreiben: Standortverbindungen mit
     * „Knotenverbund“ und alle bekannten Knoten mit Webadresse.
     *
     * @return array<string, array{url: string, node: ?string, link: ?int, cost: int}>
     */
    private function targets(MeshSettings $config): array
    {
        $state = $this->state();
        $targets = [];
        $byNode = [];
        $links = $this->pdo->query(
            'SELECT id, host, mesh_cost, mesh_url FROM site_links WHERE enabled = 1 AND mesh = 1 ORDER BY id',
        )->fetchAll();
        foreach ($links as $link) {
            $url = MeshSettings::apiUrlFor((string) $link['host'], (string) $link['mesh_url']);
            $node = $state['links'][(string) $link['id']] ?? null;
            $targets['link-' . $link['id']] = [
                'url' => $url,
                'node' => is_string($node) ? $node : null,
                'link' => (int) $link['id'],
                'cost' => max(1, (int) $link['mesh_cost']),
            ];
            if (is_string($node)) {
                $byNode[$node] = true;
            }
        }
        $nodes = $this->pdo->query("SELECT node_id, api_url FROM mesh_nodes WHERE api_url <> ''")->fetchAll();
        foreach ($nodes as $node) {
            $id = (string) $node['node_id'];
            if ($id === $config->nodeId || isset($byNode[$id])) {
                continue;
            }
            $targets['node-' . $id] = ['url' => (string) $node['api_url'], 'node' => $id, 'link' => null, 'cost' => 10];
        }

        return $targets;
    }

    private function recordLoss(string $node, bool $lost, ?int $ms = null): void
    {
        // Gleitender Mittelwert: jeder verlorene Herzschlag zählt 10 %
        $this->pdo->prepare(
            'UPDATE mesh_nodes SET loss_pct = LEAST(100, ROUND(loss_pct * 0.9 + ?)), rtt_ms = COALESCE(?, rtt_ms)'
                . ' WHERE node_id = ?',
        )->execute([$lost ? 10 : 0, $ms, $node]);
    }

    /**
     * Wegetabelle aus den Meldungen der Nachbarn berechnen und speichern.
     *
     * @return array<string, array{via: string, path: list<string>, cost: int, hops: int, info: array<string, mixed>}>
     */
    private function updateTable(MeshSettings $config): array
    {
        $fresh = gmdate('Y-m-d H:i:s', time() - $config->downAfter);
        $rows = $this->pdo->query('SELECT * FROM mesh_nodes ORDER BY node_id')->fetchAll();
        $neighbors = [];
        $before = [];
        foreach ($rows as $row) {
            $id = (string) $row['node_id'];
            $before[$id] = (int) $row['reachable'] === 1;
            if ((int) $row['direct'] !== 1 || $row['last_heard'] === null || $row['last_heard'] < $fresh) {
                continue;
            }
            $announcement = json_decode((string) $row['announcement'], true);
            $neighbors[$id] = [
                'cost' => (int) $row['link_cost'],
                'routes' => is_array($announcement['routes'] ?? null) ? $announcement['routes'] : [],
            ];
        }
        $table = RouteTable::compute($config->nodeId, $neighbors);
        $now = gmdate('Y-m-d H:i:s');
        foreach ($table as $node => $route) {
            $info = self::cleanInfo($route['info']);
            $this->pdo->prepare(
                'INSERT INTO mesh_nodes (node_id, name, api_url, sip_host, sip_port, sip_transport, ranges, guests,'
                    . ' reachable, via, path, hops, cost, last_seen) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?)'
                    . ' ON DUPLICATE KEY UPDATE reachable = 1, via = VALUES(via), path = VALUES(path),'
                    . ' hops = VALUES(hops), cost = VALUES(cost), last_seen = VALUES(last_seen),'
                    . ' name = IF(direct = 1, name, VALUES(name)), api_url = IF(direct = 1, api_url, VALUES(api_url)),'
                    . ' sip_host = IF(direct = 1, sip_host, VALUES(sip_host)),'
                    . ' sip_port = IF(direct = 1, sip_port, VALUES(sip_port)),'
                    . ' sip_transport = IF(direct = 1, sip_transport, VALUES(sip_transport)),'
                    . ' ranges = IF(direct = 1, ranges, VALUES(ranges)),'
                    . ' guests = IF(direct = 1, guests, VALUES(guests))',
            )->execute([
                $node,
                $info['name'],
                $info['api'],
                $info['sip']['host'],
                $info['sip']['port'],
                $info['sip']['transport'],
                implode(',', $info['ranges']),
                json_encode($info['guests']),
                $route['via'],
                implode(',', $route['path']),
                $route['hops'],
                $route['cost'],
                $now,
            ]);
        }
        // Nicht mehr erreichbar: Weg löschen, Nachbarschaft endet nach Ablauf der Frist
        $unreachable = array_diff(array_keys($before), array_keys($table));
        foreach ($unreachable as $node) {
            $this->pdo->prepare(
                "UPDATE mesh_nodes SET reachable = 0, via = NULL, path = '', hops = 0, cost = 0,"
                    . ' direct = IF(last_heard IS NOT NULL AND last_heard >= ?, direct, 0) WHERE node_id = ?',
            )->execute([$fresh, $node]);
        }
        $this->pdo->prepare('UPDATE mesh_nodes SET direct = 0 WHERE last_heard IS NULL OR last_heard < ?')
            ->execute([$fresh]);

        foreach ($table as $node => $route) {
            if (!($before[$node] ?? false)) {
                $this->events->record(Severity::Info, self::SOURCE, 'CENX-7001', sprintf(
                    'Knoten %s ist erreichbar (%s, %d Sprung/Sprünge).',
                    $node,
                    $route['hops'] === 1 ? 'direkt' : 'über ' . implode(' → ', array_slice($route['path'], 0, -1)),
                    $route['hops'],
                ));
            }
        }
        foreach ($unreachable as $node) {
            if ($before[$node]) {
                $this->events->record(Severity::Warning, self::SOURCE, 'CENX-7002', sprintf(
                    'Knoten %s ist nicht erreichbar. Seine Nummern bekommen die Ansage „nicht erreichbar“;'
                        . ' dieser Knoten telefoniert lokal weiter.',
                    $node,
                ));
            }
        }

        return $table;
    }

    /**
     * Gewünschte Einträge der AstDB.
     *
     * @param array<string, array{via: string}> $table
     * @return array<string, string> Schlüssel (Präfix oder Nummer) => Ziel
     */
    public function desiredRoutes(MeshSettings $config, array $table): array
    {
        $routes = [];
        $rows = $this->pdo->query('SELECT node_id, ranges, guests FROM mesh_nodes ORDER BY node_id')->fetchAll();
        // Erst die Bereiche (bei Überschneidung gewinnt die kleinere Kennung), dann Gäste als genauere Einträge
        foreach ($rows as $row) {
            $node = (string) $row['node_id'];
            if ($node === $config->nodeId) {
                continue;
            }
            foreach (array_filter(explode(',', (string) $row['ranges'])) as $range) {
                if ($config->ownsNumber($range) || isset($routes[$range])) {
                    continue;
                }
                $routes[$range] = isset($table[$node]) ? self::endpoint($table[$node]['via']) : 'down';
            }
        }
        foreach ($rows as $row) {
            $node = (string) $row['node_id'];
            if (!isset($table[$node])) {
                continue;
            }
            $guests = json_decode((string) $row['guests'], true);
            foreach (is_array($guests) ? $guests : [] as $number) {
                if (is_string($number) && preg_match('/^[0-9]{2,16}$/', $number) && !$config->ownsNumber($number)) {
                    $routes[$number] = self::endpoint($table[$node]['via']);
                }
            }
        }
        $local = json_decode($this->settings->get('mesh_local_guests', '[]'), true);
        foreach (is_array($local) ? $local : [] as $number => $endpoint) {
            $routes[(string) $number] = 'local:' . $endpoint;
        }
        ksort($routes, SORT_STRING);

        return $routes;
    }

    public static function endpoint(string $node): string
    {
        return 'cenx-node-' . $node;
    }

    /**
     * @param array<string, array{via: string}> $table
     */
    private function writeRoutes(MeshSettings $config, array $table): void
    {
        $desired = $this->desiredRoutes($config, $table);
        $state = $this->state();
        // Nach dem Start alles neu schreiben: Asterisk kann inzwischen neu gestartet sein
        $previous = $this->written ?? ($state['astdb'] ?? []);
        $full = $this->written === null;
        try {
            foreach ($desired as $key => $value) {
                if ($full || ($previous[$key] ?? null) !== $value) {
                    $this->engine->databasePut(self::ASTDB_FAMILY, (string) $key, $value);
                }
            }
            foreach (array_keys($previous) as $key) {
                if (!array_key_exists($key, $desired)) {
                    $this->engine->databaseDelete(self::ASTDB_FAMILY, (string) $key);
                }
            }
        } catch (Throwable $e) {
            $this->written = null; // beim nächsten Mal alles neu
            if (empty($state['astdb_failed'])) {
                // Nur einmal melden, nicht bei jedem Herzschlag
                $this->events->record(Severity::Error, self::SOURCE, 'CENX-7006', 'Wege nicht in Asterisk '
                    . 'geschrieben: ' . $e->getMessage());
                $state['astdb_failed'] = true;
                $this->saveState($state);
            }

            return;
        }
        $this->written = $desired;
        if (($state['astdb'] ?? null) !== $desired || !empty($state['astdb_failed'])) {
            $state['astdb'] = $desired;
            unset($state['astdb_failed']);
            $this->saveState($state);
        }
    }

    /**
     * Endpunkte für Knoten und Gäste stehen in pjsip.conf: Ändern sich Adressen
     * oder Ausweich-Konten, wird die Konfiguration neu erzeugt. Wechsel der
     * Erreichbarkeit brauchen das nicht.
     */
    private function syncConfiguration(MeshSettings $config): void
    {
        if ($this->applyConfig === null) {
            return;
        }
        $signature = hash('sha256', serialize([
            $this->pdo->query(
                'SELECT node_id, sip_host, sip_port, sip_transport FROM mesh_nodes'
                    . " WHERE sip_host <> '' ORDER BY node_id",
            )->fetchAll(),
            $this->pdo->query('SELECT endpoint, number, display_name, secret, srtp FROM mesh_guests ORDER BY endpoint')
                ->fetchAll(),
            $config->nodeId,
        ]));
        $state = $this->state();
        if (($state['config'] ?? '') === $signature) {
            return;
        }
        try {
            ($this->applyConfig)();
            $state['config'] = $signature;
            $this->saveState($state);
        } catch (Throwable $e) {
            $this->events->record(Severity::Error, self::SOURCE, 'CENX-7006', 'Asterisk-Konfiguration: '
                . $e->getMessage());
        }
    }

    // ====================================================== Stammdaten-Abgleich

    private function pullFromNeighbors(MeshSettings $config, Replicator $replicator): int
    {
        $fresh = gmdate('Y-m-d H:i:s', time() - $config->downAfter);
        $stmt = $this->pdo->prepare(
            "SELECT node_id, api_url, announcement, last_sync FROM mesh_nodes WHERE direct = 1 AND api_url <> ''"
                . ' AND last_heard >= ? ORDER BY node_id',
        );
        $stmt->execute([$fresh]);
        $requests = [];
        $meta = [];
        foreach ($stmt->fetchAll() as $row) {
            $announcement = json_decode((string) $row['announcement'], true);
            $theirs = is_array($announcement['datasets'] ?? null) ? $announcement['datasets'] : [];
            foreach ($config->datasets as $dataset) {
                if (!isset($theirs[$dataset]) || $theirs[$dataset] === $replicator->digest($dataset)) {
                    continue;
                }
                $id = $row['node_id'] . '/' . $dataset;
                $requests[$id] = [
                    'url' => $row['api_url'] . '/mesh/v1/pull',
                    'body' => $this->seal($config, [
                        'type' => 'pull',
                        'from' => $config->nodeId,
                        'dataset' => $dataset,
                        'versions' => $replicator->versions($dataset),
                    ]),
                ];
                $meta[$id] = [
                    (string) $row['node_id'],
                    $dataset,
                    $row['last_sync'] === null ? 0 : (int) strtotime($row['last_sync'] . ' UTC') * 1_000_000,
                ];
            }
        }
        if ($requests === []) {
            $this->pdo->prepare('UPDATE mesh_nodes SET last_sync = ? WHERE direct = 1 AND last_heard >= ?')
                ->execute([gmdate('Y-m-d H:i:s'), $fresh]);

            return 0;
        }
        $applied = 0;
        $reload = false;
        foreach ($this->transport->send($requests, 10) as $id => $response) {
            [$node, $dataset, $since] = $meta[$id];
            if ($response === null || $response['status'] !== 200) {
                continue;
            }
            try {
                $payload = Envelope::open($response['body'], $config->key);
            } catch (Throwable) {
                continue;
            }
            if (($payload['type'] ?? '') !== 'records' || ($payload['dataset'] ?? '') !== $dataset) {
                continue;
            }
            $records = is_array($payload['records'] ?? null) ? $payload['records'] : [];
            $result = $replicator->apply($dataset, $records, $since);
            if ($result['applied'] > 0) {
                $applied += $result['applied'];
                $reload = $reload || $dataset !== 'contacts';
                $this->events->record(Severity::Info, self::SOURCE, 'CENX-7004', sprintf(
                    '%d Datensatz/Datensätze (%s) von Knoten %s übernommen.',
                    $result['applied'],
                    $dataset,
                    $node,
                ));
            }
            foreach ($result['conflicts'] as $conflict) {
                $this->events->record(Severity::Warning, self::SOURCE, 'CENX-7003', sprintf(
                    'Konflikt bei %s: hier und auf Knoten %s während der Trennung geändert; die jüngere Änderung gilt.',
                    $conflict,
                    $node,
                ));
            }
            $this->pdo->prepare('UPDATE mesh_nodes SET last_sync = ? WHERE node_id = ?')
                ->execute([gmdate('Y-m-d H:i:s'), $node]);
        }
        if ($reload && $this->applyConfig !== null) {
            try {
                ($this->applyConfig)();
            } catch (Throwable $e) {
                $this->events->record(Severity::Error, self::SOURCE, 'CENX-7006', 'Asterisk-Konfiguration: '
                    . $e->getMessage());
            }
        }

        return $applied;
    }

    // ========================================================= Ausweich-Knoten

    /**
     * Zugänge aller Geräte dieses Knotens für den Ausweich-Knoten (B-SW-02):
     * Tischtelefon und verbundene Smartphones je Nebenstelle.
     *
     * @return list<array{endpoint: string, number: string, name: string, secret: string, srtp: bool}>
     */
    public function standbyAccounts(): array
    {
        $extensions = $this->pdo->query(
            'SELECT id, number, display_name, sip_username, sip_secret FROM extensions'
                . ' WHERE enabled = 1 ORDER BY number',
        )->fetchAll();
        $mobile = MobileDevices::activeByExtension($this->pdo);
        $deskTls = $this->pdo->query(
            "SELECT extension_id, MIN(transport = 'tls') FROM phones"
                . ' WHERE extension_id IS NOT NULL GROUP BY extension_id',
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        $out = [];
        foreach ($extensions as $ext) {
            $id = (int) $ext['id'];
            $base = [
                'number' => (string) $ext['number'],
                'name' => (string) $ext['display_name'],
            ];
            $out[] = $base + [
                'endpoint' => ConfigGenerator::endpointName($ext),
                'secret' => (string) $ext['sip_secret'],
                'srtp' => (int) ($deskTls[$id] ?? 0) === 1,
            ];
            foreach ($mobile[$id] ?? [] as $device) {
                $out[] = $base + [
                    'endpoint' => ConfigGenerator::mobileEndpointName($ext, (int) $device['id']),
                    'secret' => (string) $device['secret'],
                    'srtp' => $this->tlsAvailable,
                ];
            }
        }

        return $out;
    }

    /**
     * @param list<mixed> $accounts
     */
    private function storeGuests(string $origin, array $accounts): void
    {
        $own = array_flip(array_map(
            'strval',
            $this->pdo->query('SELECT sip_username FROM extensions')->fetchAll(PDO::FETCH_COLUMN),
        ));
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM mesh_guests WHERE origin = ?')->execute([$origin]);
            $insert = $this->pdo->prepare(
                'INSERT INTO mesh_guests (endpoint, origin, number, display_name, secret, srtp)'
                    . ' VALUES (?, ?, ?, ?, ?, ?)'
                    . ' ON DUPLICATE KEY UPDATE origin = VALUES(origin), number = VALUES(number),'
                    . ' display_name = VALUES(display_name), secret = VALUES(secret), srtp = VALUES(srtp)',
            );
            foreach (array_slice($accounts, 0, 2000) as $account) {
                if (!is_array($account)) {
                    continue;
                }
                $endpoint = (string) ($account['endpoint'] ?? '');
                $number = (string) ($account['number'] ?? '');
                $secret = (string) ($account['secret'] ?? '');
                $base = (string) preg_replace('/-m\d+$/', '', $endpoint);
                if (
                    !preg_match('/^[A-Za-z0-9_.+-]{1,64}$/', $endpoint) || !preg_match('/^[0-9]{2,16}$/', $number)
                    || $secret === '' || preg_match('/[\x00-\x1F\x7F;\s]/', $secret) || isset($own[$base])
                    || str_starts_with($endpoint, 'cenx-')
                ) {
                    continue;
                }
                $insert->execute([
                    $endpoint,
                    $origin,
                    $number,
                    mb_substr(str_replace(['"', '<', '>'], '', self::text((string) ($account['name'] ?? ''))), 0, 128),
                    $secret,
                    ($account['srtp'] ?? false) === true ? 1 : 0,
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Gäste, die gerade hier angemeldet sind und deren eigener Knoten nicht
     * erreichbar ist. Nur dann übernimmt dieser Knoten ihre Nummern.
     */
    /**
     * @param array<string, mixed> $table erreichbare Knoten
     */
    private function refreshLocalGuests(MeshSettings $config, array $table): void
    {
        $guests = [];
        $rows = $this->pdo->query('SELECT endpoint, number, origin FROM mesh_guests ORDER BY endpoint')->fetchAll();
        if ($rows !== []) {
            $registered = [];
            foreach ($this->engine->contacts() as $contact) {
                if (!in_array(strtolower($contact['status']), ['unavailable', 'unreachable', 'removed'], true)) {
                    $registered[$contact['endpoint']] = true;
                }
            }
            foreach ($rows as $row) {
                if (
                    isset($table[$row['origin']]) || !isset($registered[$row['endpoint']])
                    || $config->ownsNumber((string) $row['number'])
                ) {
                    continue;
                }
                // Mehrere Geräte einer Nummer: das erste angemeldete nimmt Anrufe an
                $guests[(string) $row['number']] ??= (string) $row['endpoint'];
            }
        }
        $json = json_encode($guests, JSON_FORCE_OBJECT);
        if ($this->settings->get('mesh_local_guests', '[]') !== $json) {
            $this->settings->set('mesh_local_guests', (string) $json);
            if ($guests !== []) {
                $this->events->record(Severity::Info, self::SOURCE, 'CENX-7007', 'Als Ausweich-Knoten angemeldet: '
                    . implode(', ', array_keys($guests)));
            }
        }
    }

    // ================================================================ Hilfen

    private static function text(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function seal(MeshSettings $config, array $payload): string
    {
        return Envelope::seal($payload, $config->key);
    }

    /**
     * Zustand des Dienstes zwischen zwei Läufen (in den Einstellungen).
     *
     * @return array<string, mixed>
     */
    private function state(): array
    {
        $state = json_decode($this->settings->get('mesh_state', '{}'), true);

        return is_array($state) ? $state : [];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function saveState(array $state): void
    {
        $this->settings->set('mesh_state', (string) json_encode($state, JSON_UNESCAPED_SLASHES));
    }

    /**
     * Antwort einer Standortverbindung einem Knoten zuordnen (für Kosten und Doppelte).
     */
    public function rememberLink(int $link, string $node): void
    {
        $state = $this->state();
        if (($state['links'][(string) $link] ?? null) !== $node) {
            $state['links'][(string) $link] = $node;
            $this->saveState($state);
        }
    }
}
