<?php

declare(strict_types=1);

namespace CentralExchange\Asterisk;

use RuntimeException;

/**
 * Minimaler Client für das Asterisk Manager Interface (AMI, TCP 5038).
 * Eine Verbindung pro Anfrage des Webinterface; Asterisk lauscht nur auf
 * 127.0.0.1 (siehe deploy/asterisk/manager.conf).
 */
final class AmiClient
{
    /** @var resource|null */
    private $socket = null;
    private int $actionId = 0;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $username,
        private readonly string $secret,
        private readonly float $timeout = 2.0,
    ) {
    }

    public function __destruct()
    {
        $this->close();
    }

    public function connect(): void
    {
        if ($this->socket !== null) {
            return;
        }

        $socket = @stream_socket_client("tcp://{$this->host}:{$this->port}", $errno, $error, $this->timeout);
        if ($socket === false) {
            throw new RuntimeException("AMI nicht erreichbar ({$this->host}:{$this->port}): {$error}");
        }
        stream_set_timeout($socket, (int) ceil($this->timeout));
        $this->socket = $socket;

        $banner = fgets($socket);
        if ($banner === false || !str_starts_with($banner, 'Asterisk Call Manager')) {
            $this->close();
            throw new RuntimeException('Unerwartete Antwort vom AMI');
        }

        $response = $this->action('Login', [
            'Username' => $this->username,
            'Secret' => $this->secret,
            'Events' => 'off',
        ]);
        if (($response['Response'] ?? '') !== 'Success') {
            $this->close();
            throw new RuntimeException('AMI-Anmeldung fehlgeschlagen: ' . ($response['Message'] ?? 'unbekannt'));
        }
    }

    public function close(): void
    {
        if ($this->socket !== null) {
            @fwrite($this->socket, "Action: Logoff\r\n\r\n");
            @fclose($this->socket);
            $this->socket = null;
        }
    }

    /**
     * Einfache Aktion mit einer Antwort.
     *
     * @param array<string, string> $fields
     * @return array<string, string>
     */
    public function action(string $action, array $fields = []): array
    {
        $id = $this->send($action, $fields);

        while (true) {
            $message = $this->readMessage();
            if (($message['ActionID'] ?? '') === $id && isset($message['Response'])) {
                return $message;
            }
        }
    }

    /**
     * Aktion, die eine Liste von Ereignissen liefert (z. B. PJSIPShowEndpoints).
     *
     * @param array<string, string> $fields
     * @return list<array<string, string>> die Listeneinträge ohne Abschlussereignis
     */
    public function listAction(string $action, array $fields = []): array
    {
        $id = $this->send($action, $fields);
        $items = [];

        while (true) {
            $message = $this->readMessage();
            if (($message['ActionID'] ?? '') !== $id) {
                continue;
            }
            if (isset($message['Response'])) {
                if ($message['Response'] === 'Error') {
                    // "No endpoints found" u. ä.: leere Liste
                    return [];
                }
                continue;
            }
            if (($message['EventList'] ?? '') === 'Complete') {
                return $items;
            }
            $items[] = $message;
        }
    }

    /**
     * @param array<string, string> $fields
     */
    private function send(string $action, array $fields): string
    {
        if ($this->socket === null && $action !== 'Login') {
            $this->connect();
        }
        if ($this->socket === null) {
            throw new RuntimeException('Keine AMI-Verbindung');
        }

        $id = 'cx-' . (++$this->actionId);
        $packet = "Action: {$action}\r\nActionID: {$id}\r\n";
        foreach ($fields as $key => $value) {
            if (preg_match('/[\r\n]/', $key . $value)) {
                throw new RuntimeException('Zeilenumbruch in AMI-Feld nicht erlaubt');
            }
            $packet .= "{$key}: {$value}\r\n";
        }
        fwrite($this->socket, $packet . "\r\n");

        return $id;
    }

    /**
     * @return array<string, string>
     */
    private function readMessage(): array
    {
        if ($this->socket === null) {
            throw new RuntimeException('Keine AMI-Verbindung');
        }

        $message = [];
        while (true) {
            $line = fgets($this->socket);
            if ($line === false) {
                $meta = stream_get_meta_data($this->socket);
                $this->close();
                throw new RuntimeException($meta['timed_out'] ? 'AMI-Zeitüberschreitung' : 'AMI-Verbindung getrennt');
            }
            $line = rtrim($line, "\r\n");
            if ($line === '') {
                if ($message !== []) {
                    return $message;
                }
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $message[substr($line, 0, $pos)] = ltrim(substr($line, $pos + 1));
            }
        }
    }
}
