<?php

declare(strict_types=1);

namespace Tx9\Provisioning;

use Tx9\Telephony\Codecs;
use Tx9\Telephony\Paging;

/**
 * Konfigurationsdateien je Hersteller (F-END-01, F-END-02): ein Konto,
 * Mailbox (Funktionscode, Standard *97), Zeitzone Wien, Firmentelefonbuch und persönliches Telefonbuch
 * des Kontos hinter der Nebenstelle, Funktionstasten
 * als Besetztlampenfeld. Dazu der eigene Provisionierungs-Zugang des Telefons
 * (Benutzername = MAC), damit es weitere Abrufe nicht mehr über den Erstzugang
 * macht, und auf Wunsch das Passwort der Weboberfläche des Telefons.
 *
 * Durchsagen und Gegensprechen: Auto-Answer per Call-Info/Alert-Info wird
 * erlaubt, und das Telefon hört auf den Multicast-Adressen der Durchsage-Gruppen
 * mit, in denen seine Nebenstelle Mitglied ist (nach Priorität, höchstens 10).
 */
final class PhoneConfig
{
    /**
     * @param list<array{0: string, 1: string}> $keys Nummer, Beschriftung
     * @param list<array{address: string, port: int, label: string, codec: string}> $multicast
     */
    public function __construct(
        public readonly string $mac,
        public readonly string $host,
        public readonly string $transport,
        public readonly string $number,
        public readonly string $displayName,
        public readonly string $username,
        public readonly string $secret,
        public readonly array $keys,
        public readonly string $phonebookBase,
        public readonly string $provisioningHost,
        public readonly string $voicemailCode = '*97',
        public readonly string $pickupCode = '*8',
        public readonly string $directedPickupCode = '**',
        public readonly string $provisioningSecret = '',
        public readonly string $adminPassword = '',
        public readonly int $sipPort = 5060,
        public readonly int $sipTlsPort = 5061,
        public readonly array $multicast = [],
        /** Ausweich-Knoten im Knotenverbund (B-SW-02): zweiter SIP-Server, leer = keiner */
        public readonly string $backupHost = '',
        /** @var list<string> Codecs in Reihenfolge (Einstellungen > Codecs), leer = Werkseinstellung des Telefons */
        public readonly array $codecs = [],
    ) {
    }

    /**
     * Codecs dieses Telefons, die der Hersteller kennt, in Reihenfolge.
     *
     * @return list<string> Herstellername bzw. Payload-Typ
     */
    private function vendorCodecs(string $vendor): array
    {
        $out = [];
        foreach ($this->codecs as $codec) {
            $name = Codecs::CATALOG[$codec][$vendor] ?? null;
            if ($name !== null) {
                $out[] = $name;
            }
        }

        return $out;
    }

    /** Grandstream: Codec-Wahl 1 bis 8 von Konto 1 */
    private const GRANDSTREAM_CODEC_SLOTS = ['P57', 'P58', 'P59', 'P60', 'P61', 'P62', 'P46', 'P98'];

    /** So viele Multicast-Kanäle trägt TX9 ein; freie Plätze werden geleert. */
    public const MULTICAST_SLOTS = 10;

    /**
     * @return list<array{address: string, port: int, label: string, codec: string}|null>
     */
    private function multicastSlots(): array
    {
        $slots = array_slice(array_values($this->multicast), 0, self::MULTICAST_SLOTS);

        return array_pad($slots, self::MULTICAST_SLOTS, null);
    }

    private function multicastCodec(int $vendorIndex): string
    {
        $codec = Paging::codec($this->multicast[0]['codec'] ?? 'g722');

        return Paging::CODECS[$codec][$vendorIndex];
    }

    /** Verschlüsselte Medien (SRTP) nur zusammen mit TLS, sonst lägen die Schlüssel offen im Netz. */
    private function srtp(): bool
    {
        return $this->transport === 'tls';
    }

    private function port(): int
    {
        return $this->transport === 'tls' ? $this->sipTlsPort : $this->sipPort;
    }

    public function yealink(): string
    {
        $active = $this->username !== '';
        $lines = [
            '#!version:1.0.0.1',
            '## Automatisch erzeugt von TX9',
            'account.1.enable = ' . ($active ? '1' : '0'),
            'account.1.label = ' . self::line($this->number),
            'account.1.display_name = ' . self::line($this->displayName),
            'account.1.auth_name = ' . self::line($this->username),
            'account.1.user_name = ' . self::line($this->username),
            'account.1.password = ' . self::line($this->secret),
            'account.1.sip_server.1.address = ' . self::line($this->host),
            'account.1.sip_server.1.port = ' . $this->port(),
            'account.1.sip_server.1.transport_type = ' . match ($this->transport) {
                'tcp' => '1',
                'tls' => '2',
                default => '0',
            },
            // Zweiter SIP-Server (Ausweich-Knoten): gleiche Zugangsdaten, gleiche Ports
            'account.1.sip_server.2.address = ' . self::line($this->backupHost),
            'account.1.sip_server.2.port = ' . $this->port(),
            'account.1.sip_server.2.transport_type = ' . match ($this->transport) {
                'tcp' => '1',
                'tls' => '2',
                default => '0',
            },
            // SRTP: über TLS Pflicht (2), sonst aus. Asterisk verlangt es dann ebenfalls.
            'account.1.srtp_encryption = ' . ($this->srtp() ? '2' : '0'),
            'account.1.subscribe_mwi_to_vm = 1',
            'voice_mail.number.1 = ' . $this->voicemailCode,
            'local_time.time_zone = +1',
            'local_time.time_zone_name = Austria(Vienna)',
            'local_time.ntp_server1 = pool.ntp.org',
            'lang.gui = German',
            'lang.wui = German',
            'voice.tone.country = Austria',
            'remote_phonebook.data.1.url = ' . self::line($this->phonebookBase . 'phonebook-yealink.xml'),
            'remote_phonebook.data.1.name = TX9',
            'remote_phonebook.data.2.url = '
                . self::line($this->phonebookBase . 'phonebook-yealink-' . $this->mac . '.xml'),
            'remote_phonebook.data.2.name = Persönlich',
            // Rufnummernanzeige aus dem Telefonbuch bei eingehenden Anrufen
            'features.remote_phonebook.enable = 1',
            'features.remote_phonebook.flash_time = 3600',
            // Ohne diese Zeilen sind die Telefonbücher zwar eingetragen, erscheinen aber
            // auf vielen Modellen (z. B. T46G, T4x mit V81) nicht unter der Taste „Verzeichnis“.
            'directory_setting.remote_phone_book.enable = 1',
            'search_in_dialing.remote_phone_book.enable = 1',
            // Firmware bis V81 (z. B. T46G 28.81) kennt die Schalter oben nicht, sondern nur
            // Vorlagen-Dateien für die Verzeichnisliste und die Suche beim Wählen.
            'directory_setting.url = '
                . self::line('https://' . $this->provisioningHost . '/provision/favorite_setting.xml'),
            'super_search.url = '
                . self::line('https://' . $this->provisioningHost . '/provision/super_search.xml'),
            'features.pickup.group_pickup_enable = 1',
            'features.pickup.group_pickup_code = ' . $this->pickupCode,
            'features.pickup.direct_pickup_enable = 1',
            'features.pickup.direct_pickup_code = ' . $this->directedPickupCode,
            // Durchsage und Gegensprechen: automatisch mit Lautsprecher annehmen, Mikrofon an
            'features.intercom.allow = 1',
            'features.intercom.mute = 0',
            'features.intercom.tone = 1',
            'features.intercom.barge = 0',
            'multicast.codec = ' . $this->multicastCodec(1),
        ];
        if ($this->backupHost !== '') {
            // Nacheinander (1): erst beim Ausfall des ersten Servers am zweiten anmelden.
            // Kurze Anmeldedauer, damit Ausfall und Rückkehr schnell bemerkt werden.
            array_push(
                $lines,
                'account.1.fallback.redundancy_type = 1',
                'account.1.fallback.timeout = 120',
                'account.1.sip_server.1.expires = 120',
                'account.1.sip_server.1.retry_counts = 3',
                'account.1.sip_server.2.expires = 120',
                'account.1.sip_server.2.retry_counts = 3',
            );
        }
        if ($this->codecs !== []) {
            // Codecs: eingeschaltete in Reihenfolge (Priorität 1 = bevorzugt), die übrigen aus
            $enabled = $this->vendorCodecs('yealink');
            foreach (Codecs::CATALOG as $info) {
                if ($info['yealink'] === null) {
                    continue;
                }
                $pos = array_search($info['yealink'], $enabled, true);
                $lines[] = "account.1.codec.{$info['yealink']}.enable = " . ($pos === false ? '0' : '1');
                if ($pos !== false) {
                    $lines[] = "account.1.codec.{$info['yealink']}.priority = " . ($pos + 1);
                }
            }
        }
        foreach ($this->multicastSlots() as $i => $channel) {
            $n = $i + 1;
            $lines[] = "multicast.listen_address.{$n}.ip_address = "
                . ($channel === null ? '' : self::line($channel['address'] . ':' . $channel['port']));
            $lines[] = "multicast.listen_address.{$n}.label = "
                . ($channel === null ? '' : self::line($channel['label']));
        }
        if ($this->provisioningSecret !== '') {
            $lines[] = 'static.auto_provision.server.url = '
                . self::line('https://' . $this->provisioningHost . '/provision/');
            $lines[] = 'static.auto_provision.server.username = ' . self::line($this->mac);
            $lines[] = 'static.auto_provision.server.password = ' . self::line($this->provisioningSecret);
        }
        if ($this->adminPassword !== '') {
            $lines[] = 'static.security.user_password = admin:' . self::line($this->adminPassword);
        }
        foreach ($this->keys as $i => [$number, $label]) {
            $n = $i + 1;
            $lines[] = "linekey.{$n}.type = 16";
            $lines[] = "linekey.{$n}.value = " . self::line($number);
            $lines[] = "linekey.{$n}.line = 1";
            $lines[] = "linekey.{$n}.label = " . self::line($label);
        }

        return implode("\n", $lines) . "\n";
    }

    public function snom(): string
    {
        $host = $this->host . ':' . $this->port()
            . ($this->transport === 'udp' ? '' : ';transport=' . $this->transport);
        $out = '<?xml version="1.0" encoding="utf-8"?>' . "\n<settings>\n<phone-settings e=\"2\">\n";
        $settings = [
            ['user_active', 1, $this->username !== '' ? 'on' : 'off'],
            ['user_realname', 1, $this->displayName],
            ['user_name', 1, $this->username],
            ['user_pname', 1, $this->username],
            ['user_pass', 1, $this->secret],
            ['user_host', 1, $host],
            ['user_mailbox', 1, $this->voicemailCode],
            ['user_srtp', 1, $this->srtp() ? 'on' : 'off'],
            ['user_savp', 1, $this->srtp() ? 'mandatory' : 'off'],
            ['language', null, 'Deutsch'],
            ['web_language', null, 'Deutsch'],
            ['tone_scheme', null, 'AUT'],
            ['timezone', null, 'AUT+1'],
            ['ntp_server', null, 'pool.ntp.org'],
            ['tbook_url', null, $this->phonebookBase . 'phonebook-snom-' . $this->mac . '.xml'],
            // Durchsage und Gegensprechen: Auto-Answer per Alert-Info/Call-Info, wenn frei
            ['answer_after_policy', null, 'idle'],
            ['multicast_listen', null, $this->multicast === [] ? 'off' : 'on'],
        ];
        // Ausweich-Knoten: zweite Identität mit denselben Zugangsdaten, Snom wechselt bei Ausfall
        // der ersten dorthin (user_failover_identity) und kehrt zurück, sobald sie wieder geht
        if ($this->backupHost !== '') {
            $backup = $this->backupHost . ':' . $this->port()
                . ($this->transport === 'udp' ? '' : ';transport=' . $this->transport);
            array_push(
                $settings,
                ['user_active', 2, $this->username !== '' ? 'on' : 'off'],
                ['user_realname', 2, $this->displayName],
                ['user_name', 2, $this->username],
                ['user_pname', 2, $this->username],
                ['user_pass', 2, $this->secret],
                ['user_host', 2, $backup],
                ['user_srtp', 2, $this->srtp() ? 'on' : 'off'],
                ['user_savp', 2, $this->srtp() ? 'mandatory' : 'off'],
                ['user_failover_identity', 1, '2'],
                ['user_expiry', 1, '120'],
            );
        }
        if ($this->codecs !== []) {
            // Codecs je Identität in Reihenfolge, DTMF (telephone-event) immer dazu
            $list = implode(',', [...$this->vendorCodecs('snom'), 'telephone-event']);
            $settings[] = ['codec_priority_list', 1, $list];
            if ($this->backupHost !== '') {
                $settings[] = ['codec_priority_list', 2, $list];
            }
        }
        foreach ($this->multicastSlots() as $i => $channel) {
            $settings[] = ['mc_address', $i + 1, $channel === null ? ''
                : $channel['address'] . ':' . $channel['port'] . ',name=' . str_replace(',', ' ', $channel['label'])];
        }
        if ($this->provisioningSecret !== '') {
            $server = 'https://' . $this->mac . ':' . rawurlencode($this->provisioningSecret)
                . '@' . $this->provisioningHost . '/provision/snom' . $this->mac . '.xml';
            $settings[] = ['setting_server', null, $server];
        }
        if ($this->adminPassword !== '') {
            $settings[] = ['admin_mode_password', null, $this->adminPassword];
            $settings[] = ['http_user', null, 'admin'];
            $settings[] = ['http_pass', null, $this->adminPassword];
        }
        foreach ($settings as [$name, $idx, $value]) {
            $out .= '<' . $name . ($idx !== null ? ' idx="' . $idx . '"' : '') . ' perm="">'
                . self::xml($value) . '</' . $name . ">\n";
        }
        $out .= "</phone-settings>\n<functionKeys e=\"2\">\n";
        foreach ($this->keys as $i => [$number]) {
            $out .= '<fkey idx="' . $i . '" context="active" label="" perm="">blf &lt;sip:'
                . self::xml($number) . '@' . self::xml($this->host) . "&gt;</fkey>\n";
        }

        return $out . "</functionKeys>\n</settings>\n";
    }

    public function grandstream(): string
    {
        $values = [
            'P271' => $this->username !== '' ? '1' : '0',
            'P270' => $this->number,
            'P47' => $this->host . ':' . $this->port(),
            // Zweiter SIP-Server (Ausweich-Knoten), Konto 1
            'P2312' => $this->backupHost === '' ? '' : $this->backupHost . ':' . $this->port(),
            'P35' => $this->username,
            'P36' => $this->username,
            'P34' => $this->secret,
            'P3' => $this->displayName,
            'P33' => $this->voicemailCode,
            'P130' => match ($this->transport) {
                'tcp' => '1',
                'tls' => '2',
                default => '0',
            },
            // SRTP-Modus: 2 = eingeschaltet und erzwungen, 0 = aus
            'P183' => $this->srtp() ? '2' : '0',
            'P64' => 'CET-1CEST-2,M3.5.0/02:00:00,M10.5.0/03:00:00',
            'P30' => 'pool.ntp.org',
            'P330' => '3',
            // Grandstream lädt <P331>/phonebook.xml: Firma und persönliche Kontakte dieses Telefons
            'P331' => (string) preg_replace('#^https://#', '', $this->phonebookBase) . 'pb-' . $this->mac,
            'P332' => '60',
            // Auto-Answer per Call-Info (Konto 1) für Durchsage und Gegensprechen
            'P298' => '1',
            'P1568' => $this->multicastCodec(2),
        ];
        // Multicast-Kanäle: Adresse und Beschriftung paarweise ab P1569, Kanal 1 = höchste Priorität
        foreach ($this->multicastSlots() as $i => $channel) {
            $values['P' . (1569 + 2 * $i)] = $channel === null ? '' : $channel['address'] . ':' . $channel['port'];
            $values['P' . (1570 + 2 * $i)] = $channel === null ? '' : $channel['label'];
        }
        $payloads = $this->vendorCodecs('grandstream');
        if ($payloads !== []) {
            // Codec-Wahl 1 bis 8 (Konto 1); freie Plätze wiederholen den letzten Codec
            foreach (self::GRANDSTREAM_CODEC_SLOTS as $i => $p) {
                $values[$p] = $payloads[$i] ?? $payloads[count($payloads) - 1];
            }
        }
        if ($this->backupHost !== '') {
            // Anmeldedauer in Minuten: kurz, damit Ausfall und Rückkehr schnell bemerkt werden
            $values['P32'] = '2';
        }
        if ($this->provisioningSecret !== '') {
            $values['P212'] = '2';
            $values['P237'] = $this->provisioningHost . '/provision';
            $values['P1360'] = $this->mac;
            $values['P1361'] = $this->provisioningSecret;
        }
        if ($this->adminPassword !== '') {
            $values['P2'] = $this->adminPassword;
        }
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<gs_provision version=\"1\">\n<mac>"
            . self::xml($this->mac) . "</mac>\n<config version=\"1\">\n";
        foreach ($values as $p => $value) {
            $out .= "<{$p}>" . self::xml($value) . "</{$p}>\n";
        }

        return $out . "</config>\n</gs_provision>\n";
    }

    /** Eine Zeile im Yealink-Format: keine Zeilenumbrüche. */
    private static function line(string $value): string
    {
        return (string) preg_replace('/[\x00-\x1F\x7F]/', '', $value);
    }

    public static function xml(string $value): string
    {
        return htmlspecialchars(self::line($value), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
