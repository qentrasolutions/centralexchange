<?php

declare(strict_types=1);

namespace Tx9\Asterisk;

use Tx9\Pbx\EngineStatus;
use Tx9\Pbx\PbxEngine;
use RuntimeException;
use Throwable;

/**
 * Live-Status von Asterisk über AMI (F-UI-04). Ist Asterisk nicht
 * erreichbar, meldet das Dashboard „nicht verbunden“ statt eines Fehlers.
 */
final class AsteriskEngine implements PbxEngine
{
    public function __construct(private readonly AmiClient $ami)
    {
    }

    public function status(): EngineStatus
    {
        try {
            $this->ami->connect();
            $core = $this->ami->action('CoreStatus');
            $settings = $this->ami->action('CoreSettings');
            $endpoints = $this->ami->listAction('PJSIPShowEndpoints');
            $registrations = $this->ami->listAction('PJSIPShowRegistrationsOutbound');
        } catch (Throwable) {
            return new EngineStatus(false, services: ['asterisk' => false]);
        }

        $onlineExtensions = [];
        $reachableTrunks = [];
        foreach ($endpoints as $endpoint) {
            $name = $endpoint['ObjectName'] ?? '';
            $online = ($endpoint['DeviceState'] ?? 'Unavailable') !== 'Unavailable';
            if (str_starts_with($name, 'tx9-trunk-')) {
                $reachableTrunks[$name] = $online;
            } elseif ($online) {
                // Telefon und Webclient (…-web) derselben Nebenstelle zählen einmal
                $onlineExtensions[preg_replace('/-web$/', '', $name)] = true;
            }
        }
        $registeredExtensions = count($onlineExtensions);
        // Trunks mit Registrierung zählen nur, wenn sie registriert sind.
        foreach ($registrations as $registration) {
            $endpoint = preg_replace('/-reg$/', '', $registration['ObjectName'] ?? '') ?? '';
            if (isset($reachableTrunks[$endpoint])) {
                $reachableTrunks[$endpoint] = $reachableTrunks[$endpoint]
                    && ($registration['Status'] ?? '') === 'Registered';
            }
        }

        return new EngineStatus(
            true,
            registeredEndpoints: $registeredExtensions,
            registeredTrunks: count(array_filter($reachableTrunks)),
            activeCalls: (int) ($core['CoreCurrentCalls'] ?? 0),
            services: ['asterisk' => true],
            // "20.6.0~dfsg+~cs6…" der Distributionspakete auf "20.6.0" kürzen
            version: 'Asterisk ' . preg_replace('/[~+-].*$/', '', $settings['AsteriskVersion'] ?? ''),
        );
    }

    public function reload(): void
    {
        $this->ami->connect();
        foreach (['res_pjsip.so', 'res_rtp_asterisk.so', 'pbx_config.so', 'app_voicemail.so'] as $module) {
            $response = $this->ami->action('Reload', ['Module' => $module]);
            if (($response['Response'] ?? '') !== 'Success') {
                $reason = $response['Message'] ?? '';
                throw new RuntimeException("Asterisk-Reload von {$module} fehlgeschlagen: {$reason}");
            }
        }
        // Warteschlangen, Wartemusik, Parken, Konferenzen: fehlt ein Modul, telefoniert die Anlage trotzdem.
        foreach (['app_queue.so', 'res_musiconhold.so', 'res_parking.so', 'app_confbridge.so'] as $module) {
            $this->ami->action('Reload', ['Module' => $module]);
        }
    }

    public function trunkStates(): array
    {
        try {
            $this->ami->connect();
            $endpoints = $this->ami->listAction('PJSIPShowEndpoints');
            $registrations = $this->ami->listAction('PJSIPShowRegistrationsOutbound');
        } catch (Throwable) {
            return [];
        }
        $states = [];
        foreach ($endpoints as $endpoint) {
            $name = $endpoint['ObjectName'] ?? '';
            if (str_starts_with($name, 'tx9-trunk-') || str_starts_with($name, 'tx9-site-')) {
                $states[$name] = ($endpoint['DeviceState'] ?? 'Unavailable') !== 'Unavailable';
            }
        }
        foreach ($registrations as $registration) {
            $name = preg_replace('/-reg$/', '', $registration['ObjectName'] ?? '') ?? '';
            if (isset($states[$name])) {
                $states[$name] = ($registration['Status'] ?? '') === 'Registered';
            }
        }

        return $states;
    }

    public function contacts(): array
    {
        try {
            $this->ami->connect();
            $items = $this->ami->listAction('PJSIPShowContacts');
        } catch (Throwable) {
            return [];
        }
        $contacts = [];
        foreach ($items as $item) {
            if (($item['Event'] ?? '') !== 'ContactList') {
                continue;
            }
            $rtt = $item['RoundtripUsec'] ?? '';
            $contacts[] = [
                'endpoint' => (string) ($item['Endpoint'] ?? ''),
                'uri' => (string) ($item['Uri'] ?? ''),
                'address' => trim(
                    ($item['ViaAddr'] ?? '') . (isset(
                        $item['ViaPort'],
                    ) && $item['ViaPort'] !== '0' ? ':' . $item['ViaPort'] : ''),
                    ':',
                ),
                'user_agent' => (string) ($item['UserAgent'] ?? ''),
                'status' => (string) ($item['Status'] ?? ''),
                'rtt_ms' => ctype_digit($rtt) && (int) $rtt > 0 ? intdiv((int) $rtt, 1000) : null,
            ];
        }

        return $contacts;
    }

    public function queues(): array
    {
        try {
            $this->ami->connect();
            $items = $this->ami->listAction('QueueStatus');
        } catch (Throwable) {
            return [];
        }
        $queues = [];
        foreach ($items as $item) {
            $queue = (string) ($item['Queue'] ?? '');
            if (!str_starts_with($queue, 'tx9-queue-')) {
                continue;
            }
            $queues[$queue] ??= [
                'waiting' => 0,
                'longest_wait' => 0,
                'completed' => 0,
                'abandoned' => 0,
                'holdtime' => 0,
                'talktime' => 0,
                'agents' => [],
                'callers' => [],
            ];
            switch ($item['Event'] ?? '') {
                case 'QueueParams':
                    $queues[$queue]['waiting'] = (int) ($item['Calls'] ?? 0);
                    $queues[$queue]['completed'] = (int) ($item['Completed'] ?? 0);
                    $queues[$queue]['abandoned'] = (int) ($item['Abandoned'] ?? 0);
                    $queues[$queue]['holdtime'] = (int) ($item['Holdtime'] ?? 0);
                    $queues[$queue]['talktime'] = (int) ($item['TalkTime'] ?? 0);
                    break;
                case 'QueueMember':
                    $queues[$queue]['agents'][] = [
                        'name' => (string) ($item['Name'] ?? $item['Location'] ?? ''),
                        'interface' => (string) ($item['Location'] ?? $item['Interface'] ?? ''),
                        'status' => (string) ($item['Status'] ?? ''),
                        'paused' => ($item['Paused'] ?? '0') === '1',
                        'calls' => (int) ($item['CallsTaken'] ?? 0),
                        'in_call' => ($item['InCall'] ?? '0') === '1',
                        'last_call' => (int) ($item['LastCall'] ?? 0),
                        'dynamic' => ($item['Membership'] ?? '') === 'dynamic',
                    ];
                    break;
                case 'QueueEntry':
                    $wait = (int) ($item['Wait'] ?? 0);
                    $queues[$queue]['longest_wait'] = max($queues[$queue]['longest_wait'], $wait);
                    $number = (string) ($item['CallerIDNum'] ?? '');
                    $name = (string) ($item['CallerIDName'] ?? '');
                    $queues[$queue]['callers'][] = [
                        'position' => (int) ($item['Position'] ?? 0),
                        'number' => $number === '<unknown>' ? '' : $number,
                        'name' => $name === '<unknown>' ? '' : $name,
                        'wait' => $wait,
                        'channel' => (string) ($item['Channel'] ?? ''),
                    ];
                    break;
            }
        }
        foreach ($queues as &$state) {
            usort($state['callers'], static fn (array $a, array $b): int => $a['position'] <=> $b['position']);
        }
        unset($state);

        return $queues;
    }

    public function queuePause(string $queue, string $interface, bool $paused, string $reason = ''): void
    {
        $fields = ['Interface' => $interface, 'Paused' => $paused ? 'true' : 'false'];
        if ($queue !== '') {
            $fields['Queue'] = $queue;
        }
        if ($reason !== '') {
            $fields['Reason'] = $reason;
        }
        $this->expectSuccess('QueuePause', $fields);
    }

    public function hangupChannels(string $prefix): int
    {
        if ($prefix === '') {
            return 0;
        }
        try {
            $this->ami->connect();
            $items = $this->ami->listAction('CoreShowChannels');
        } catch (Throwable) {
            return 0;
        }
        $count = 0;
        foreach ($items as $item) {
            $channel = (string) ($item['Channel'] ?? '');
            if (($item['Event'] ?? '') !== 'CoreShowChannel' || !str_starts_with($channel, $prefix)) {
                continue;
            }
            $response = $this->ami->action('Hangup', ['Channel' => $channel]);
            if (($response['Response'] ?? '') === 'Success') {
                $count++;
            }
        }

        return $count;
    }

    public function databaseGet(string $family, string $key): ?string
    {
        $this->ami->connect();
        foreach ($this->ami->listAction('DBGet', ['Family' => $family, 'Key' => $key]) as $item) {
            if (isset($item['Val'])) {
                return (string) $item['Val'];
            }
        }

        return null;
    }

    public function databasePut(string $family, string $key, string $value): void
    {
        $this->ami->connect();
        $response = $this->ami->action('DBPut', ['Family' => $family, 'Key' => $key, 'Val' => $value]);
        if (($response['Response'] ?? '') !== 'Success') {
            throw new RuntimeException((string) ($response['Message'] ?? 'DBPut'));
        }
    }

    public function databaseDelete(string $family, string $key): void
    {
        $this->ami->connect();
        $this->ami->action('DBDel', ['Family' => $family, 'Key' => $key]);
    }

    public function extensionStates(): array
    {
        try {
            $this->ami->connect();
            $items = $this->ami->listAction('ExtensionStateList');
        } catch (Throwable) {
            return [];
        }
        $states = [];
        foreach ($items as $item) {
            if (($item['Context'] ?? '') !== 'tx9-local' || !ctype_digit($item['Exten'] ?? '')) {
                continue;
            }
            $states[(string) $item['Exten']] = self::extensionState((int) ($item['Status'] ?? -1));
        }

        return $states;
    }

    /**
     * Bitmaske von ast_extension_states: 1 im Gespräch, 2 besetzt, 4 nicht
     * erreichbar, 8 klingelt, 16 gehalten; 0 frei, -1/-2 unbekannt.
     */
    public static function extensionState(int $status): string
    {
        return match (true) {
            $status < 0 || ($status & 4) === 4 => 'unavailable',
            ($status & 8) === 8 => 'ringing',
            ($status & 16) === 16 => 'onhold',
            ($status & 2) === 2 => 'busy',
            ($status & 1) === 1 => 'inuse',
            default => 'idle',
        };
    }

    public function notifyEndpoint(string $endpoint, string $event): void
    {
        $this->expectSuccess('PJSIPNotify', ['Endpoint' => $endpoint, 'Variable' => 'Event=' . $event]);
    }

    public function queueLogin(string $queue, string $interface, string $memberName, string $stateInterface): void
    {
        $this->expectSuccess('QueueAdd', [
            'Queue' => $queue,
            'Interface' => $interface,
            'MemberName' => $memberName,
            'StateInterface' => $stateInterface,
        ]);
    }

    public function queueLogout(string $queue, string $interface): void
    {
        $this->expectSuccess('QueueRemove', ['Queue' => $queue, 'Interface' => $interface]);
    }

    public function voicemailRemove(string $mailbox, string $folder, string $id): void
    {
        $this->expectSuccess('VoicemailRemove', [
            'Context' => 'default',
            'Mailbox' => $mailbox,
            'Folder' => $folder,
            'ID' => $id,
        ]);
    }

    public function voicemailMove(string $mailbox, string $folder, string $id, string $toFolder): void
    {
        $this->expectSuccess('VoicemailMove', [
            'Context' => 'default',
            'Mailbox' => $mailbox,
            'Folder' => $folder,
            'ID' => $id,
            'ToFolder' => $toFolder,
        ]);
    }

    public function originate(
        string $channel,
        string $context,
        string $exten,
        string $callerId,
        int $timeoutSeconds = 30,
        array $variables = [],
    ): void {
        $fields = [
            'Channel' => $channel,
            'Context' => $context,
            'Exten' => $exten,
            'Priority' => '1',
            'CallerID' => $callerId,
            'Timeout' => (string) (max(5, $timeoutSeconds) * 1000),
            'Async' => 'true',
        ];
        if ($variables !== []) {
            $pairs = [];
            foreach ($variables as $name => $value) {
                $pairs[] = $name . '=' . str_replace([',', "\r", "\n"], '', $value);
            }
            $fields['Variable'] = implode(',', $pairs);
        }
        $this->expectSuccess('Originate', $fields);
    }

    public function channels(): array
    {
        try {
            $this->ami->connect();
            $items = $this->ami->listAction('CoreShowChannels');
        } catch (Throwable) {
            return [];
        }
        $clean = static fn (mixed $value): string => ($value ?? '') === '<unknown>' ? '' : (string) ($value ?? '');
        $channels = [];
        foreach ($items as $item) {
            if (($item['Event'] ?? '') !== 'CoreShowChannel') {
                continue;
            }
            $duration = 0;
            if (preg_match('/^(\d+):(\d{2}):(\d{2})$/', (string) ($item['Duration'] ?? ''), $m)) {
                $duration = (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3];
            }
            $channels[] = [
                'channel' => (string) ($item['Channel'] ?? ''),
                'state' => (string) ($item['ChannelStateDesc'] ?? ''),
                'caller_number' => $clean($item['CallerIDNum'] ?? null),
                'caller_name' => $clean($item['CallerIDName'] ?? null),
                'connected_number' => $clean($item['ConnectedLineNum'] ?? null),
                'connected_name' => $clean($item['ConnectedLineName'] ?? null),
                'duration' => $duration,
                'bridge' => (string) ($item['BridgeId'] ?? ''),
                'context' => (string) ($item['Context'] ?? ''),
                'exten' => (string) ($item['Exten'] ?? ''),
                'uniqueid' => (string) ($item['Uniqueid'] ?? ''),
            ];
        }

        return $channels;
    }

    public function blindTransfer(string $channel, string $context, string $exten): void
    {
        $this->expectSuccess('BlindTransfer', ['Channel' => $channel, 'Context' => $context, 'Exten' => $exten]);
    }

    public function hangup(string $channel): void
    {
        $this->expectSuccess('Hangup', ['Channel' => $channel]);
    }

    public function parkedCalls(): array
    {
        try {
            $this->ami->connect();
            $items = $this->ami->listAction('ParkedCalls');
        } catch (Throwable) {
            return [];
        }
        $calls = [];
        foreach ($items as $item) {
            if (($item['Event'] ?? '') !== 'ParkedCall') {
                continue;
            }
            $number = (string) ($item['ParkeeCallerIDNum'] ?? '');
            $name = (string) ($item['ParkeeCallerIDName'] ?? '');
            $calls[] = [
                'lot' => (string) ($item['Parkinglot'] ?? ''),
                'space' => (string) ($item['ParkingSpace'] ?? ''),
                'number' => $number === '<unknown>' ? '' : $number,
                'name' => $name === '<unknown>' ? '' : $name,
                'duration' => (int) ($item['ParkingDuration'] ?? 0),
                'timeout' => (int) ($item['ParkingTimeout'] ?? 0),
            ];
        }
        usort($calls, static fn (array $a, array $b): int => [$a['lot'], (int) $a['space']]
            <=> [$b['lot'], (int) $b['space']]);

        return $calls;
    }

    public function emergencyCalls(): array
    {
        try {
            $this->ami->connect();
            $items = $this->ami->listAction('CoreShowChannels');
        } catch (Throwable) {
            return [];
        }
        $calls = [];
        foreach ($items as $item) {
            if (($item['Event'] ?? '') !== 'CoreShowChannel' || ($item['Context'] ?? '') !== 'tx9-emergency') {
                continue;
            }
            $channel = (string) ($item['Channel'] ?? '');
            // Die Rufnummer ist dann schon die für die Leitstelle; die Nebenstelle steht in einer Variablen
            try {
                $extension = (string) ($this->ami->action('Getvar', [
                    'Channel' => $channel,
                    'Variable' => 'TX9_EXTENSION',
                ])['Value'] ?? '');
            } catch (Throwable) {
                $extension = '';
            }
            $duration = 0;
            if (preg_match('/^(\d+):(\d{2}):(\d{2})$/', (string) ($item['Duration'] ?? ''), $m)) {
                $duration = (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3];
            }
            $caller = (string) ($item['CallerIDNum'] ?? '');
            $calls[] = [
                'number' => (string) ($item['Exten'] ?? ''),
                'extension' => preg_match('/^[0-9]+$/', $extension) ? $extension : '',
                'caller' => $caller === '<unknown>' ? '' : $caller,
                'duration' => $duration,
                'uniqueid' => (string) ($item['Uniqueid'] ?? ''),
            ];
        }

        return $calls;
    }

    public function conferences(): array
    {
        try {
            $this->ami->connect();
            $rooms = $this->ami->listAction('ConfbridgeListRooms');
            $result = [];
            foreach ($rooms as $room) {
                $name = (string) ($room['Conference'] ?? '');
                if (($room['Event'] ?? '') !== 'ConfbridgeListRooms' || !str_starts_with($name, 'tx9-room-')) {
                    continue;
                }
                $participants = [];
                foreach ($this->ami->listAction('ConfbridgeList', ['Conference' => $name]) as $item) {
                    if (($item['Event'] ?? '') !== 'ConfbridgeList') {
                        continue;
                    }
                    $number = (string) ($item['CallerIDNum'] ?? '');
                    $callerName = (string) ($item['CallerIDName'] ?? '');
                    $participants[] = [
                        'channel' => (string) ($item['Channel'] ?? ''),
                        'number' => $number === '<unknown>' ? '' : $number,
                        'name' => $callerName === '<unknown>' ? '' : $callerName,
                        'moderator' => ($item['Admin'] ?? 'No') === 'Yes',
                        'muted' => ($item['Muted'] ?? 'No') === 'Yes',
                        'duration' => (int) ($item['AnsweredTime'] ?? 0),
                    ];
                }
                $result[$name] = ['locked' => ($room['Locked'] ?? 'No') === 'Yes', 'participants' => $participants];
            }
        } catch (Throwable) {
            return [];
        }

        return $result;
    }

    public function conferenceAction(string $room, string $action, string $channel = ''): void
    {
        $actions = [
            'mute' => 'ConfbridgeMute',
            'unmute' => 'ConfbridgeUnmute',
            'kick' => 'ConfbridgeKick',
            'lock' => 'ConfbridgeLock',
            'unlock' => 'ConfbridgeUnlock',
        ];
        if (!isset($actions[$action])) {
            throw new RuntimeException("Unbekannte Konferenz-Aktion: {$action}");
        }
        $fields = ['Conference' => $room];
        if (in_array($action, ['mute', 'unmute', 'kick'], true)) {
            $fields['Channel'] = $channel;
        }
        $this->expectSuccess($actions[$action], $fields);
    }

    public function modulesLoaded(array $modules): ?array
    {
        try {
            $this->ami->connect();
            $out = [];
            foreach ($modules as $module) {
                // ModuleCheck antwortet mit Success (und Version), wenn das Modul geladen ist
                $response = $this->ami->action('ModuleCheck', ['Module' => $module]);
                $out[$module] = ($response['Response'] ?? '') === 'Success';
            }

            return $out;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, string> $fields
     */
    private function expectSuccess(string $action, array $fields): void
    {
        $this->ami->connect();
        $response = $this->ami->action($action, $fields);
        if (($response['Response'] ?? '') !== 'Success') {
            throw new RuntimeException("{$action}: " . ($response['Message'] ?? 'fehlgeschlagen'));
        }
    }
}
