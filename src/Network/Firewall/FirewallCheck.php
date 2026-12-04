<?php

declare(strict_types=1);

namespace Cenx\Network\Firewall;

use Cenx\Network\NetworkSettings;
use InvalidArgumentException;
use RuntimeException;

/**
 * Führt die Firewall-Prüfung aus und sammelt die Rohdaten (Facts).
 *
 * Vom Server aus geprüft werden: öffentliche Adresse und NAT-Verhalten über
 * öffentliche STUN-Server, DNS, und ob die Dienste lokal laufen. Ob Ports von
 * außen erreichbar sind und ob ein SIP-ALG im Router steckt, kann nur eine
 * Gegenstelle außerhalb des eigenen Netzes feststellen (bin/cenx-firewall-probe).
 * Ohne Gegenstelle bleiben diese Punkte ehrlich „nicht geprüft“.
 *
 * Läuft als www-data und braucht keine root-Rechte. Asterisk wird nicht angehalten.
 */
final class FirewallCheck
{
    public const MARKER_FILE = '/.well-known/acme-challenge/cenx-id';
    /** So viele Ports aus dem RTP-Bereich werden stichprobenartig getestet. */
    public const RTP_SAMPLES = 12;

    /** @var list<string> */
    private array $log = [];
    /** @var \Closure(string): list<string> */
    private readonly \Closure $resolveDomain;

    /**
     * @param (callable(string): list<string>)|null $resolveDomain Auflösung des Domainnamens für die
     *        DNS-Prüfung. Standard ist der Resolver des Systems; besser ist ein öffentlicher DNS-Server,
     *        weil der lokale Router den eigenen Namen oft anders (intern) auflöst.
     */
    public function __construct(
        private readonly string $acmeDir,
        private readonly string $certificateFile,
        private readonly ProbeClient $probeClient = new ProbeClient(),
        private readonly float $stunTimeout = 1.5,
        ?callable $resolveDomain = null,
    ) {
        $this->resolveDomain = $resolveDomain !== null
            ? \Closure::fromCallable($resolveDomain)
            : static fn (string $domain): array => self::resolve($domain);
    }

    /**
     * @param array<string, string> $settings Inhalt der Tabelle settings
     */
    public function run(array $settings, CheckSettings $check): Report
    {
        $this->log = [];
        $f = new Facts();
        try {
            $network = NetworkSettings::fromSettings($settings);
        } catch (InvalidArgumentException) {
            $network = new NetworkSettings();
        }
        $f->configuredExternal = $network->externalAddress;
        $f->localNets = $network->localNets;
        $f->sipNets = $network->firewallEnabled ? $network->sipNets : [];
        $f->firewallManaged = $network->firewallEnabled;
        $f->rtpStart = $network->rtpStart;
        $f->rtpEnd = $network->rtpEnd;
        $f->sipPort = $network->sipPort;
        $f->sipTlsPort = $network->sipTlsPort;
        $f->fqdn = trim($settings['fqdn'] ?? '');

        $this->stun($f, $check->stunServers);
        if ($f->configuredExternal !== '') {
            $f->configuredExternalIps = self::resolve($f->configuredExternal);
            $this->line(
                "resolving '{$f->configuredExternal}'",
                $f->configuredExternalIps === [] ? 'failed' : implode(', ', $f->configuredExternalIps),
            );
        }
        if ($f->fqdn !== '') {
            $f->fqdnIps = array_values(array_unique(($this->resolveDomain)($f->fqdn)));
            $this->line("resolving '{$f->fqdn}'", $f->fqdnIps === [] ? 'failed' : implode(', ', $f->fqdnIps));
        }
        $this->local($f);
        $this->identity($f);

        $f->probeConfigured = $check->probeConfigured();
        if ($f->probeConfigured) {
            $this->probe($f, $check);
            if ($f->probeError === null) {
                $this->sipAlg($f, $check);
            }
        } else {
            $this->log[] = t('Keine Gegenstelle eingerichtet: Prüfungen von außen entfallen.');
        }

        return new Report(Evaluator::evaluate($f), $this->log);
    }

    /**
     * @param list<string> $servers
     */
    private function stun(Facts $f, array $servers): void
    {
        $socket = @stream_socket_server('udp://0.0.0.0:0', $errno, $errstr, STREAM_SERVER_BIND);
        if ($socket === false) {
            $this->line('opening UDP socket', 'failed: ' . $errstr);

            return;
        }
        foreach ($servers as $server) {
            $parsed = Stun::server($server);
            if ($parsed === null) {
                continue;
            }
            $ips = filter_var($parsed['host'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
                ? [$parsed['host']]
                : (@gethostbynamel($parsed['host']) ?: []);
            if ($ips === []) {
                $this->line("resolving '{$parsed['host']}'", 'failed');
                $f->stun[] = ['server' => $server, 'error' => 'DNS'];
                continue;
            }
            $this->line("resolving '{$parsed['host']}'", 'done');
            $address = $ips[0] . ':' . $parsed['port'];
            $f->localIp ??= self::localAddressTowards($ips[0], $parsed['port']);

            $tx = random_bytes(12);
            $answer = null;
            for ($try = 0; $try < 2 && $answer === null; $try++) {
                @stream_socket_sendto($socket, Stun::request($tx), 0, $address);
                $answer = self::receive(
                    $socket,
                    $this->stunTimeout,
                    static fn (string $p): ?array => Stun::parse($p, $tx),
                );
            }
            if ($answer === null) {
                $this->line("STUN {$server}", 'no answer');
                $f->stun[] = ['server' => $server, 'error' => 'timeout'];
                continue;
            }
            $this->line("STUN {$server}", "{$answer['ip']}:{$answer['port']}");
            $f->stun[] = ['server' => $server, 'ip' => $answer['ip'], 'port' => $answer['port']];
        }
        fclose($socket);
        if ($f->localIp !== null) {
            $this->line('local address', $f->localIp);
        }
    }

    /** Laufen die Dienste auf dem Server selbst? */
    private function local(Facts $f): void
    {
        $ports = ['http' => 80, 'https' => 443, 'sip-tcp' => $f->sipPort, 'sip-tls' => $f->sipTlsPort];
        foreach ($ports as $key => $port) {
            $conn = @stream_socket_client("tcp://127.0.0.1:{$port}", $errno, $errstr, 1.0);
            $f->local[$key] = $conn !== false;
            if ($conn !== false) {
                fclose($conn);
            }
            $this->line("testing local port {$port}/tcp", $f->local[$key] ? 'listening' : 'not listening');
        }

        $f->local['sip-udp'] = false;
        $socket = @stream_socket_client('udp://127.0.0.1:' . $f->sipPort, $errno, $errstr, 1.0);
        if ($socket !== false) {
            $name = (string) stream_socket_get_name($socket, false);
            $port = (int) substr($name, (int) strrpos($name, ':') + 1);
            @fwrite($socket, self::options('127.0.0.1', '127.0.0.1', $port, 'udp'));
            $reply = self::receive(
                $socket,
                1.5,
                static fn (string $p): ?string => str_starts_with($p, 'SIP/2.0') ? $p : null,
            );
            $f->local['sip-udp'] = $reply !== null;
            fclose($socket);
        }
        $this->line("testing local port {$f->sipPort}/udp", $f->local['sip-udp'] ? 'answering' : 'no answer');
    }

    /** Kennung für Port 80 und Zertifikat für 443/5061: so ist klar, dass dieser Server antwortet. */
    private function identity(Facts $f): void
    {
        $marker = @file_get_contents($this->acmeDir . self::MARKER_FILE);
        $f->marker = is_string($marker) && trim($marker) !== '' ? trim($marker) : null;

        $pem = @file_get_contents($this->certificateFile);
        if (is_string($pem) && preg_match('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $pem, $m)) {
            $fingerprint = @openssl_x509_fingerprint($m[0], 'sha256');
            $f->tlsFingerprint = is_string($fingerprint) ? strtolower($fingerprint) : null;
        }
    }

    private function probe(Facts $f, CheckSettings $check): void
    {
        $target = $f->publicIp() ?? ($f->configuredExternalIps[0] ?? null);
        if ($target === null) {
            $f->probeError = t('Die öffentliche Adresse ist unbekannt (kein STUN, keine eingetragene Adresse).');

            return;
        }
        $nonce = time() . '-' . bin2hex(random_bytes(8));
        $host = $f->fqdn !== '' ? $f->fqdn : $target;

        $rtpSockets = $this->bindRtpSamples($f);
        $payload = 'CENX-RTP ' . $nonce;
        $request = [
            'version' => ProbeClient::PROTOCOL_VERSION,
            'nonce' => $nonce,
            'target' => $target,
            'checks' => [
                ['id' => 'http', 'type' => 'http', 'port' => 80, 'path' => self::MARKER_FILE, 'host' => $host],
                ['id' => 'https', 'type' => 'tls', 'port' => 443, 'host' => $host],
                ['id' => 'websocket', 'type' => 'websocket', 'port' => 443, 'path' => '/ws', 'host' => $host],
                ['id' => 'sip-udp', 'type' => 'sip-udp', 'port' => $f->sipPort],
                ['id' => 'sip-tcp', 'type' => 'sip-tcp', 'port' => $f->sipPort],
                ['id' => 'sip-tls', 'type' => 'sip-tls', 'port' => $f->sipTlsPort, 'host' => $host],
                ['id' => 'rtp', 'type' => 'udp-send', 'ports' => array_keys($rtpSockets), 'payload' => $payload],
            ],
        ];
        $this->line("asking probe {$check->probeUrl} to test {$target}", '...');
        try {
            $answer = $this->probeClient->send($check, $request);
        } catch (RuntimeException $e) {
            $f->probeError = $e->getMessage();
            $this->line('probe', 'failed: ' . $e->getMessage());
            self::closeAll($rtpSockets);

            return;
        }
        $f->probeSeenIp = is_string($answer['seen_ip'] ?? null) ? $answer['seen_ip'] : null;
        $f->probeTarget = is_string($answer['target'] ?? null) ? $answer['target'] : $target;
        foreach ((array) ($answer['results'] ?? []) as $id => $result) {
            if (is_string($id) && is_array($result)) {
                $f->probe[$id] = $result;
                $view = ProbeResultView::from($result);
                $text = $view->response !== '' ? $view->response
                    : ($view->status !== null ? 'HTTP ' . $view->status
                    : ($view->reachable ? 'open' : ($view->error !== '' ? $view->error : 'closed')));
                if ($id !== 'rtp') {
                    $this->line("testing {$id} from outside", $text);
                }
            }
        }

        // Die Pakete liegen inzwischen im Puffer der Sockets
        $f->rtpTested = array_keys($rtpSockets);
        $deadline = microtime(true) + 2.0;
        $pending = $rtpSockets;
        while ($pending !== [] && microtime(true) < $deadline) {
            $read = array_values($pending);
            $write = $except = null;
            $wait = max(0, $deadline - microtime(true));
            if (@stream_select($read, $write, $except, (int) $wait, (int) (($wait - (int) $wait) * 1e6)) < 1) {
                break;
            }
            foreach ($read as $socket) {
                $port = array_search($socket, $pending, true);
                $data = @stream_socket_recvfrom($socket, 1500);
                if ($port !== false && is_string($data) && $data === $payload . ' ' . $port) {
                    $f->rtpReceived[] = $port;
                    unset($pending[$port]);
                }
            }
        }
        foreach ($f->rtpTested as $port) {
            $received = in_array($port, $f->rtpReceived, true);
            $this->line("testing port {$port}/udp from outside", $received ? 'received' : 'nothing received');
        }
        self::closeAll($rtpSockets);
    }

    private function sipAlg(Facts $f, CheckSettings $check): void
    {
        $f->algTested = true;
        $endpoint = CheckSettings::probeEndpoint($check->probeUrl);
        $ips = $endpoint === null ? [] : self::resolve($endpoint['host']);
        if ($endpoint === null || $ips === []) {
            $f->algError = t('Adresse der Gegenstelle lässt sich nicht auflösen.');

            return;
        }
        $socket = @stream_socket_client("udp://{$ips[0]}:{$check->probeSipPort}", $errno, $errstr, 2.0);
        if ($socket === false) {
            $f->algError = $errstr;

            return;
        }
        $name = (string) stream_socket_get_name($socket, false);
        $localIp = substr($name, 0, (int) strrpos($name, ':'));
        $localPort = (int) substr($name, (int) strrpos($name, ':') + 1);
        $nonce = time() . '-' . bin2hex(random_bytes(8));
        $tag = $nonce . '.' . hash_hmac('sha256', 'alg:' . $nonce, $check->probeToken);
        $invite = SipAlg::invite($localIp, $localPort, $endpoint['host'], $check->probeSipPort, $f->rtpStart, $tag);

        $echo = null;
        for ($try = 0; $try < 2 && $echo === null; $try++) {
            @fwrite($socket, $invite);
            $echo = self::receive($socket, 2.0, static fn (string $p): ?string => SipAlg::echoFrom($p));
        }
        fclose($socket);
        $f->algReply = $echo !== null;
        if ($echo !== null) {
            $f->algChanges = SipAlg::differences($invite, $echo);
        }
        $state = $echo === null ? 'no answer' : ($f->algChanges === [] ? 'not detected' : 'DETECTED');
        $this->line('detecting SIP ALG', $state);
    }

    /**
     * Freie Ports aus dem RTP-Bereich öffnen, gleichmäßig verteilt.
     *
     * @return array<int, resource>
     */
    private function bindRtpSamples(Facts $f): array
    {
        $sockets = [];
        $span = $f->rtpEnd - $f->rtpStart;
        for ($i = 0; $i < self::RTP_SAMPLES; $i++) {
            $port = $f->rtpStart + intdiv($span * $i, self::RTP_SAMPLES - 1);
            $port -= $port % 2; // RTP nutzt gerade Ports
            if ($port < $f->rtpStart || isset($sockets[$port])) {
                continue;
            }
            // Belegt Asterisk den Port gerade für ein Gespräch, den nächsten freien nehmen
            for ($candidate = $port; $candidate <= min($port + 20, $f->rtpEnd); $candidate += 2) {
                $socket = @stream_socket_server("udp://0.0.0.0:{$candidate}", $errno, $errstr, STREAM_SERVER_BIND);
                if ($socket !== false) {
                    $sockets[$candidate] = $socket;
                    break;
                }
            }
        }
        ksort($sockets);

        return $sockets;
    }

    /**
     * @param array<int, resource> $sockets
     */
    private static function closeAll(array $sockets): void
    {
        foreach ($sockets as $socket) {
            fclose($socket);
        }
    }

    /**
     * Auf ein passendes UDP-Paket warten.
     *
     * @template T
     * @param resource $socket
     * @param callable(string): (T|null) $accept
     * @return T|null
     */
    private static function receive($socket, float $timeout, callable $accept): mixed
    {
        $deadline = microtime(true) + $timeout;
        while (($left = $deadline - microtime(true)) > 0) {
            $read = [$socket];
            $write = $except = null;
            if (@stream_select($read, $write, $except, (int) $left, (int) (($left - (int) $left) * 1e6)) < 1) {
                return null;
            }
            $packet = @stream_socket_recvfrom($socket, 65535);
            if (is_string($packet) && $packet !== '') {
                $result = $accept($packet);
                if ($result !== null) {
                    return $result;
                }
            }
        }

        return null;
    }

    private static function localAddressTowards(string $ip, int $port): ?string
    {
        // UDP „verbinden“ sendet nichts, legt aber die ausgehende Netzwerkkarte fest
        $socket = @stream_socket_client("udp://{$ip}:{$port}", $errno, $errstr, 1.0);
        if ($socket === false) {
            return null;
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $local = substr($name, 0, (int) strrpos($name, ':'));

        return filter_var($local, FILTER_VALIDATE_IP) !== false ? $local : null;
    }

    /**
     * @return list<string> IPv4-Adressen
     */
    private static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        return array_values(@gethostbynamel($host) ?: []);
    }

    private static function options(string $localIp, string $target, int $localPort, string $transport): string
    {
        $id = bin2hex(random_bytes(8));

        return "OPTIONS sip:{$target} SIP/2.0\r\n"
            . 'Via: SIP/2.0/' . strtoupper($transport) . " {$localIp}:{$localPort};branch=z9hG4bK{$id};rport\r\n"
            . "Max-Forwards: 70\r\n"
            . "From: <sip:cenx-check@{$localIp}>;tag={$id}\r\n"
            . "To: <sip:{$target}>\r\n"
            . "Call-ID: {$id}@cenx-check\r\n"
            . "CSeq: 1 OPTIONS\r\n"
            . "User-Agent: CENX firewall check\r\n"
            . "Content-Length: 0\r\n\r\n";
    }

    private function line(string $what, string $result): void
    {
        $this->log[] = "{$what}... {$result}";
    }
}
