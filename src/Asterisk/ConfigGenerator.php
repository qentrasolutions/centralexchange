<?php

declare(strict_types=1);

namespace Tx9\Asterisk;

use Tx9\Network\Cidr;
use Tx9\Network\NetworkSettings;
use Tx9\Telephony\Codecs;
use Tx9\Telephony\FeatureCodes;
use Tx9\Mail\MailSettings;
use InvalidArgumentException;

/**
 * Erzeugt die Asterisk-Konfiguration aus den Daten der Datenbank (RB-04).
 *
 * Reine Funktion: Daten rein, Dateiinhalte raus. Schreiben und Neuladen
 * übernimmt AsteriskConfigurator. Die Dateien landen in einem eigenen
 * Verzeichnis, das die Grundkonfiguration per #include einbindet.
 *
 * Kontexte im Wählplan:
 *   tx9-internal   Nebenstellen wählen hier (Kurzwahl, Notruf, Amtsholung)
 *   tx9-outbound   ordnet externe Nummern einer Berechtigungsstufe zu
 *   tx9-route      prüft Berechtigung, Sperren und Limit, wählt über Trunks mit Ausfallroute
 *   tx9-emergency  Notrufe, immer erlaubt, Notruf-Trunk zuerst (F-TEL-07)
 *   tx9-inbound    Anrufe von Trunks, Zuordnung der Durchwahlen (F-TEL-03)
 *   tx9-trunk-in   Rufziel je Trunk für Anrufe ohne eingehende Regel (Weiterleiten an)
 *   tx9-ext-<nr>   Klingeln, Umleitungen und Voicemail je Nebenstelle (F-TEL-05)
 */
final class ConfigGenerator
{
    private FeatureGenerator $features;

    private SpyGenerator $spy;
    private WakeupGenerator $wakeup;

    private FollowMeGenerator $followMe;
    private ParkConferenceGenerator $parkConf;
    private PagingGenerator $paging;
    private MeshGenerator $mesh;
    private FaxGenerator $fax;

    /** @var list<array<string, mixed>> */
    private array $rules = [];

    /** @var list<string> aktive Notrufnummern */
    private array $emergencyNumbers = [];

    private CallRestrictions $restrictions;

    /** SIP über TLS verfügbar (Zertifikat eingesetzt) */
    /** SRTP mit Schlüsseltausch per SDES, ohne Rückfall auf unverschlüsseltes RTP */
    private const SRTP_REQUIRED = [
        'media_encryption' => 'sdes',
        'media_encryption_optimistic' => 'no',
    ];

    /**
     * TLS für SIP: nur TLS 1.2 mit Vorwärtsgeheimnis (ECDHE) und AEAD-Verfahren.
     * ECDSA- und RSA-Varianten, damit beide Zertifikatsarten funktionieren.
     */
    public const TLS_CIPHERS = 'ECDHE-ECDSA-AES256-GCM-SHA384,ECDHE-RSA-AES256-GCM-SHA384,'
        . 'ECDHE-ECDSA-CHACHA20-POLY1305,ECDHE-RSA-CHACHA20-POLY1305,'
        . 'ECDHE-ECDSA-AES128-GCM-SHA256,ECDHE-RSA-AES128-GCM-SHA256';

    private bool $tls = false;

    /** Sprache der Asterisk-Systemansagen (Einstellungen > Allgemein > Ansagen) */
    private string $language = self::DEFAULT_PROMPT_LANGUAGE;

    public const DEFAULT_PROMPT_LANGUAGE = 'de';

    /** Ansagesprachen, für die install.sh Sprachpakete einspielt */
    public const PROMPT_LANGUAGES = ['de', 'en'];

    /** Codecs je Gerätetyp (Einstellungen > Codecs) */
    private Codecs $codecs;

    /** @var list<array<string, mixed>> Durchwahlblöcke, deren Durchwahl als Anrufer-ID dient */
    private array $callerIdBlocks = [];

    private const HEADER = "; Automatisch erzeugt von TX9. Nicht von Hand ändern:\n"
        . "; Änderungen gehen beim nächsten Übernehmen verloren.\n";

    /**
     * @param list<array<string, mixed>> $extensions Zeilen aus `extensions` (nur aktive)
     * @param list<array<string, mixed>> $trunks     Zeilen aus `trunks` (nur aktive), nach Priorität sortiert
     * @param list<array<string, mixed>> $dids       Zeilen aus `dids`
     * @param array<string, string>      $settings
     * @return array<string, string> Dateiname => Inhalt
     */
    public function generate(
        array $extensions,
        array $trunks,
        array $dids,
        array $settings,
        ?PbxData $data = null,
    ): array {
        $byId = [];
        foreach ($extensions as $ext) {
            $byId[(int) $ext['id']] = $ext;
        }
        $data ??= new PbxData();
        $this->codecs = Codecs::fromSettings($settings);
        $this->language = self::promptLanguage($settings);
        $this->tls = ($settings['tls_cert_file'] ?? '') !== '' && ($settings['tls_key_file'] ?? '') !== '';
        $this->features = new FeatureGenerator($data, $byId, $settings);
        $this->parkConf = new ParkConferenceGenerator($data, $byId, $this->features);
        $this->spy = new SpyGenerator($data, $byId, $this->features);
        $this->wakeup = new WakeupGenerator($byId, $this->features, $settings);
        $this->paging = new PagingGenerator($data, $byId, $this->features);
        $this->fax = new FaxGenerator($data, $settings);
        $this->mesh = new MeshGenerator(
            $data,
            $this->features,
            self::outboundPrefix($settings),
            array_map(static fn (array $ext): string => self::endpointName($ext), array_values($extensions)),
        );
        $this->followMe = new FollowMeGenerator($data, $byId, self::outboundPrefix($settings));
        $this->rules = $data?->outboundRules ?? [];
        $this->emergencyNumbers = $data->emergencyNumbers();
        $this->callerIdBlocks = array_values(array_filter(
            $dids,
            static fn (array $did): bool => (int) ($did['enabled'] ?? 1) === 1
                && (int) ($did['block_digits'] ?? 0) > 0
                && (int) ($did['block_caller_id'] ?? 0) === 1,
        ));
        $this->restrictions = new CallRestrictions(
            $data?->restrictions ?? [],
            $data?->groups ?? [],
            $data?->blockedOutbound ?? [],
        );

        return [
            'pjsip.conf' => $this->pjsip($extensions, $trunks),
            'extensions.conf' => $this->dialplan($extensions, $trunks, $dids, $byId, $settings, $data),
            'voicemail.conf' => $this->voicemail($extensions, $settings),
            'queues.conf' => $this->features->queuesConf(self::HEADER),
            'musiconhold.conf' => $this->features->mohConf(self::HEADER),
            'res_parking.conf' => $this->parkConf->resParkingConf(self::HEADER),
            'confbridge.conf' => $this->parkConf->confbridgeConf(self::HEADER),
            'transports.conf' => $this->transports($settings),
            'rtp.conf' => $this->rtp($settings),
        ];
    }

    /**
     * @param array<string, string> $settings
     */
    public static function outboundPrefix(array $settings): string
    {
        return preg_match('/^[0-9]$/', $settings['outbound_prefix'] ?? '') === 1 ? $settings['outbound_prefix'] : '0';
    }

    /**
     * Sprache der Systemansagen (Mailbox, Konferenz, Parken, Zahlen). Ohne
     * eigene Einstellung die Standardsprache des Webinterfaces, sonst Deutsch.
     * Fehlt eine Ansage auf Deutsch, spielt Asterisk die englische.
     *
     * @param array<string, string> $settings
     */
    public static function promptLanguage(array $settings): string
    {
        foreach ([$settings['prompt_language'] ?? '', $settings['default_language'] ?? ''] as $language) {
            if (in_array($language, self::PROMPT_LANGUAGES, true)) {
                return $language;
            }
        }

        return self::DEFAULT_PROMPT_LANGUAGE;
    }

    /**
     * Eigene Standard-Wartemusik für Halten am Telefon (moh_suggest) und für
     * MusicOnHold ohne eigene Klasse.
     *
     * @return array<string, string>
     */
    private function mohOptions(): array
    {
        $class = $this->features->defaultMohClass();

        return $class === null ? [] : ['moh_suggest' => $class];
    }

    public static function endpointName(array $extension): string
    {
        return ConfigValue::identifier((string) $extension['sip_username']);
    }

    /**
     * Zweiter Endpunkt je Nebenstelle für den Webclient (WebRTC über WebSocket,
     * DTLS-SRTP, ICE). Tischtelefone und Browser brauchen unterschiedliche
     * Medienoptionen, deshalb ein eigener Endpunkt mit derselben Nebenstelle.
     */
    public static function webEndpointName(array $extension): string
    {
        return ConfigValue::identifier(self::endpointName($extension) . '-web');
    }

    /**
     * Eigener Endpunkt je per QR-Code verbundenem Smartphone, damit sich jedes
     * Gerät einzeln sperren lässt (Tabelle mobile_devices).
     */
    public static function mobileEndpointName(array $extension, int $deviceId): string
    {
        return ConfigValue::identifier(self::endpointName($extension) . '-m' . $deviceId);
    }

    /**
     * Wählziel einer Nebenstelle: Tischtelefon, Browser und verbundene
     * Smartphones klingeln gleichzeitig.
     */
    public static function dialTarget(array $extension): string
    {
        $target = 'PJSIP/' . self::endpointName($extension) . '&PJSIP/' . self::webEndpointName($extension);
        foreach (self::mobileDevices($extension) as $device) {
            $target .= '&PJSIP/' . self::mobileEndpointName($extension, $device['id']);
        }

        return $target;
    }

    /**
     * @param array<string, mixed> $extension
     * @return list<array{id: int, secret: string}>
     */
    private static function mobileDevices(array $extension): array
    {
        $devices = $extension['mobile_devices'] ?? [];

        return is_array($devices) ? array_values($devices) : [];
    }

    public static function trunkName(array $trunk): string
    {
        return 'tx9-trunk-' . (int) $trunk['id'];
    }

    // ------------------------------------------------------------------ PJSIP

    /**
     * @param list<array<string, mixed>> $extensions
     * @param list<array<string, mixed>> $trunks
     */
    private function pjsip(array $extensions, array $trunks): string
    {
        $out = self::HEADER;

        foreach ($extensions as $ext) {
            $name = self::endpointName($ext);
            $number = ConfigValue::number((string) $ext['number']);
            $display = ConfigValue::text((string) $ext['display_name']);
            $permission = NumberClass::tryFrom((string) $ext['outbound_permission']) ?? NumberClass::Internal;

            // Kein fester Transport: Telefone melden sich je nach Einstellung über UDP, TCP oder
            // TLS an, Asterisk antwortet über den Transport, mit dem der Kontakt registriert ist.
            $endpoint = [
                'type' => 'endpoint',
                'context' => 'tx9-internal',
                'disallow' => 'all',
                'allow' => implode(',', $this->codecs->desk($ext)),
                'auth' => $name . '-auth',
                'aors' => $name,
                'callerid' => "\"{$display}\" <{$number}>",
                'direct_media' => 'no',
                'rtp_symmetric' => 'yes',
                'force_rport' => 'yes',
                'rewrite_contact' => 'yes',
                'dtmf_mode' => 'rfc4733',
                'device_state_busy_at' => '1',
            ];
            if ($this->hasMailbox($ext)) {
                $endpoint['mailboxes'] = $number . '@default';
            }
            $endpoint += $this->features->pickupOptions((int) ($ext['id'] ?? 0));
            $endpoint += $this->mohOptions();
            $setVars = [
                'TX9_RECORD=' . ((int) ($ext['recording_enabled'] ?? 0) === 1 ? '1' : '0'),
                'TX9_PROMPTREC=' . ((int) ($ext['may_record_prompts'] ?? 0) === 1 ? '1' : '0'),
                'TX9_EXTENSION=' . $number,
                'TX9_PERM=' . $permission->level(),
                'TX9_OUTBOUND_CID=' . ($this->optionalNumber($ext['outbound_caller_id'] ?? null)
                    ?: $this->blockCallerId($number)),
                'TX9_CLIR=' . ((int) ($ext['caller_id_restricted'] ?? 0) === 1 ? '1' : '0'),
            ];
            $exempt = $this->restrictions->exemptVar((int) ($ext['id'] ?? 0));
            if ($exempt !== '') {
                // Ausnahmen von zentralen Anrufbeschränkungen
                $setVars[] = 'TX9_EXEMPT=' . $exempt;
            }
            $spy = SpyGenerator::setVar($ext);
            if ($spy !== null) {
                // Mithören, Flüstern, Aufschalten: höchste erlaubte Stufe
                $setVars[] = $spy;
            }
            $out .= $this->section($name, $endpoint + $this->deskMediaEncryption($ext), $setVars);
            $out .= $this->section($name . '-auth', [
                'type' => 'auth',
                'auth_type' => 'userpass',
                'username' => $name,
                'password' => ConfigValue::secret((string) $ext['sip_secret']),
            ]);
            $out .= $this->section($name, [
                'type' => 'aor',
                'max_contacts' => (string) max(1, (int) ($ext['max_contacts'] ?? 1)),
                'remove_existing' => 'yes',
                'qualify_frequency' => '60',
            ]);
            $out .= $this->webEndpoint($ext, $endpoint, $setVars);
            foreach (self::mobileDevices($ext) as $device) {
                $out .= $this->mobileEndpoint($ext, $endpoint, $setVars, $device, $this->tls);
            }
        }

        foreach ($trunks as $trunk) {
            $name = self::trunkName($trunk);
            $host = ConfigValue::host((string) $trunk['host']);
            $port = (int) ($trunk['port'] ?? 5060);
            $transport = in_array($trunk['transport'] ?? 'udp', ['udp', 'tcp', 'tls'], true)
                ? (string) $trunk['transport']
                : 'udp';
            $uri = "sip:{$host}:{$port}" . ($transport === 'udp' ? '' : ";transport={$transport}");
            $username = (string) ($trunk['username'] ?? '');
            $hasAuth = $username !== '' && (string) ($trunk['secret'] ?? '') !== '';

            $endpoint = [
                'type' => 'endpoint',
                'transport' => 'tx9-' . $transport,
                'context' => 'tx9-inbound',
                'disallow' => 'all',
                'allow' => ConfigValue::codecs((string) ($trunk['codecs'] ?? 'alaw')) ?: 'alaw',
                'aors' => $name,
                'direct_media' => 'no',
                'rtp_symmetric' => 'yes',
                'force_rport' => 'yes',
                'rewrite_contact' => 'yes',
                'dtmf_mode' => 'rfc4733',
                'send_pai' => 'yes',
            ];
            $endpoint += $this->mohOptions();
            if ($hasAuth) {
                $endpoint['outbound_auth'] = $name . '-auth';
            }
            if (($trunk['from_user'] ?? '') !== '' && $trunk['from_user'] !== null) {
                $endpoint['from_user'] = ConfigValue::identifier((string) $trunk['from_user']);
            }
            if (($trunk['from_domain'] ?? '') !== '' && $trunk['from_domain'] !== null) {
                $endpoint['from_domain'] = ConfigValue::host((string) $trunk['from_domain']);
            }
            $proxy = '';
            if (($trunk['outbound_proxy'] ?? '') !== '' && $trunk['outbound_proxy'] !== null) {
                $proxy = 'sip:' . ConfigValue::host((string) $trunk['outbound_proxy']) . '\;lr';
                $endpoint['outbound_proxy'] = $proxy;
            }
            if ((int) ($trunk['srtp'] ?? 0) === 1) {
                // Verschlüsselte Medien (SDES), wie es Anbieter mit TLS meist verlangen
                $endpoint['media_encryption'] = 'sdes';
                $endpoint['media_encryption_optimistic'] = 'no';
            }
            if ((int) ($trunk['t38'] ?? 0) === 1) {
                // Fax über T.38 (UDPTL) mit Fehlerkorrektur durch Redundanz; ohne T.38 als G.711-Audio
                $endpoint['t38_udptl'] = 'yes';
                $endpoint['t38_udptl_ec'] = 'redundancy';
                $endpoint['t38_udptl_maxdatagram'] = '400';
                $endpoint['t38_udptl_nat'] = 'yes';
            }

            $out .= "; Trunk: " . ConfigValue::text((string) $trunk['name']) . "\n";
            // Anrufe ohne eingehende Regel finden so das Rufziel ihres Trunks
            $out .= $this->section(
                $name,
                $endpoint,
                FeatureGenerator::hasTrunkRouting($trunk) ? ['TX9_TRUNK=' . (int) $trunk['id']] : [],
            );
            if ($hasAuth) {
                $out .= $this->section($name . '-auth', [
                    'type' => 'auth',
                    'auth_type' => 'userpass',
                    'username' => ConfigValue::identifier($username),
                    'password' => ConfigValue::secret((string) $trunk['secret']),
                ]);
            }
            $out .= $this->section($name, [
                'type' => 'aor',
                'contact' => $uri,
                // Kein qualify: Manche Provider beantworten OPTIONS nicht, und Asterisk würde
                // den Trunk dann als unerreichbar sperren. Der Status kommt aus der Registrierung.
                'qualify_frequency' => '0',
            ]);
            if (($trunk['auth_mode'] ?? 'register') === 'register' && $hasAuth) {
                // Registriert wird die Rufnummer (From-User), angemeldet mit dem Benutzernamen;
                // bei den meisten Anbietern ist beides gleich.
                $aor = ($trunk['from_user'] ?? '') !== '' && $trunk['from_user'] !== null
                    ? ConfigValue::identifier((string) $trunk['from_user'])
                    : ConfigValue::identifier($username);
                $domain = ($trunk['from_domain'] ?? '') !== '' && $trunk['from_domain'] !== null
                    ? ConfigValue::host((string) $trunk['from_domain'])
                    : "{$host}:{$port}";
                $registration = [
                    'type' => 'registration',
                    'transport' => 'tx9-' . $transport,
                    'outbound_auth' => $name . '-auth',
                    'server_uri' => $uri,
                    'client_uri' => "sip:{$aor}@{$domain}",
                    'contact_user' => $aor,
                    'retry_interval' => '60',
                    'forbidden_retry_interval' => '600',
                    'expiration' => '300',
                    'line' => 'yes',
                    'endpoint' => $name,
                ];
                if ($proxy !== '') {
                    $registration['outbound_proxy'] = $proxy;
                }
                $out .= $this->section($name . '-reg', $registration);
            }
            $out .= $this->section($name . '-identify', [
                'type' => 'identify',
                'endpoint' => $name,
                'match' => $host,
            ]);
        }

        return $out . $this->features->pjsipSites($this->section(...)) . $this->mesh->pjsip($this->section(...));
    }

    /**
     * Browser-Endpunkt des Webclients (Abschnitt 5.12): gleiche Rechte und
     * Variablen wie das Tischtelefon, aber WebRTC (DTLS-SRTP, ICE, AVPF,
     * rtcp-mux) und Opus. Der Webclient meldet sich über wss://<domain>/ws an.
     *
     * @param array<string, mixed> $ext
     * @param array<string, string> $phoneEndpoint
     * @param list<string> $setVars
     */
    private function webEndpoint(array $ext, array $phoneEndpoint, array $setVars): string
    {
        $name = self::webEndpointName($ext);
        $endpoint = [
            'type' => 'endpoint',
            'context' => $phoneEndpoint['context'],
            'disallow' => 'all',
            // Nur browsertaugliche Codecs (Opus, G.722, G.711), siehe Codecs::webrtcSafe()
            'allow' => implode(',', $this->codecs->webrtc()),
            'auth' => $name . '-auth',
            'aors' => $name,
            'callerid' => $phoneEndpoint['callerid'],
            'webrtc' => 'yes',
            'dtls_auto_generate_cert' => 'yes',
            'direct_media' => 'no',
            'rtp_symmetric' => 'yes',
            'force_rport' => 'yes',
            'rewrite_contact' => 'yes',
            'dtmf_mode' => 'rfc4733',
            'device_state_busy_at' => '1',
        ];
        $inherited = [
            'mailboxes', 'named_call_group', 'named_pickup_group', 'call_group', 'pickup_group', 'moh_suggest',
        ];
        foreach ($inherited as $option) {
            if (isset($phoneEndpoint[$option])) {
                $endpoint[$option] = $phoneEndpoint[$option];
            }
        }

        $out = $this->section($name, $endpoint, $setVars);
        $out .= $this->section($name . '-auth', [
            'type' => 'auth',
            'auth_type' => 'userpass',
            'username' => $name,
            'password' => ConfigValue::secret((string) $ext['sip_secret']),
        ]);

        return $out . $this->section($name, [
            'type' => 'aor',
            'max_contacts' => '5', // mehrere Tabs oder Browser
            'remove_existing' => 'yes',
            'qualify_frequency' => '30',
        ]);
    }

    /**
     * Endpunkt eines per QR-Code verbundenen Smartphones (Softphone-App): gleiche
     * Rechte und Variablen wie das Tischtelefon, eigenes Passwort, ein Kontakt.
     * Mit TLS sind verschlüsselte Medien Pflicht (SRTP, Schlüssel per SDES über
     * TLS): Gespräche ohne Verschlüsselung lehnt Asterisk ab. Die App bekommt bei
     * der Provisionierung dieselbe Vorgabe.
     *
     * @param array<string, mixed> $ext
     * @param array<string, string> $phoneEndpoint
     * @param list<string> $setVars
     * @param array{id: int, secret: string} $device
     */
    private function mobileEndpoint(array $ext, array $phoneEndpoint, array $setVars, array $device, bool $tls): string
    {
        $name = self::mobileEndpointName($ext, (int) $device['id']);
        $endpoint = array_merge($phoneEndpoint, [
            'allow' => implode(',', $this->codecs->mobile($ext)),
            'auth' => $name . '-auth',
            'aors' => $name,
        ]);
        if ($tls) {
            $endpoint += self::SRTP_REQUIRED;
        }

        $out = "; Smartphone {$device['id']} der Nebenstelle " . ConfigValue::number((string) $ext['number']) . "\n";
        $out .= $this->section($name, $endpoint, $setVars);
        $out .= $this->section($name . '-auth', [
            'type' => 'auth',
            'auth_type' => 'userpass',
            'username' => $name,
            'password' => ConfigValue::secret((string) $device['secret']),
        ]);

        return $out . $this->section($name, [
            'type' => 'aor',
            'max_contacts' => '1',
            'remove_existing' => 'yes',
            'qualify_frequency' => '60',
        ]);
    }

    /**
     * Tischtelefone einer Nebenstelle: Sind alle zugeordneten Telefone auf TLS
     * eingestellt (desk_srtp, siehe AsteriskConfigurator), bekommen sie bei der
     * Provisionierung SRTP als Pflicht, und Asterisk verlangt es ebenfalls.
     * Gemischte oder unverschlüsselte Anmeldungen bleiben unverändert.
     *
     * @param array<string, mixed> $ext
     * @return array<string, string>
     */
    private function deskMediaEncryption(array $ext): array
    {
        return $this->tls && !empty($ext['desk_srtp']) ? self::SRTP_REQUIRED : [];
    }

    // ------------------------------------------------------- Transports und NAT

    /**
     * SIP-Transports mit NAT-Angaben (S-03) und, sobald ein Zertifikat vorliegt,
     * SIP über TLS (NF-SEC-06) sowie WebSocket für WebRTC. Den WebSocket nimmt
     * Apache unter /ws per HTTPS an und reicht ihn an Asterisk weiter.
     *
     * @param array<string, string> $settings
     */
    private function transports(array $settings): string
    {
        $nat = [];
        $external = trim($settings['public_ip'] ?? '');
        if ($external !== '') {
            $host = ConfigValue::host($external);
            $nat['external_media_address'] = $host;
            $nat['external_signaling_address'] = $host;
        }
        $localNets = [];
        foreach (Cidr::parseList($settings['nat_local_nets'] ?? '') as $net) {
            $localNets[] = (string) $net;
        }

        $out = self::HEADER . "\n";
        // Einstellbar unter Einstellungen > Netzwerk; ein Neuladen baut die Transports neu auf
        [$sipPort, $tlsPort] = NetworkSettings::sipPorts($settings);
        $base = ['type' => 'transport', 'allow_reload' => 'yes'];
        $out .= $this->transport(
            'tx9-udp',
            $base + ['protocol' => 'udp', 'bind' => '0.0.0.0:' . $sipPort] + $nat,
            $localNets
        );
        $out .= $this->transport(
            'tx9-tcp',
            $base + ['protocol' => 'tcp', 'bind' => '0.0.0.0:' . $sipPort] + $nat,
            $localNets
        );

        $cert = $settings['tls_cert_file'] ?? '';
        $key = $settings['tls_key_file'] ?? '';
        if ($cert !== '' && $key !== '') {
            $out .= $this->transport('tx9-tls', $base + [
                'protocol' => 'tls',
                'bind' => '0.0.0.0:' . $tlsPort,
                'cert_file' => $this->path($cert),
                'priv_key_file' => $this->path($key),
                'method' => 'tlsv1_2',
                'cipher' => self::TLS_CIPHERS,
                'verify_client' => 'no',
                'verify_server' => 'no',
            ] + $nat, $localNets);
        }
        $out .= $this->transport('tx9-ws', $base + ['protocol' => 'ws', 'bind' => '0.0.0.0'], []);

        return $out;
    }

    /**
     * @param array<string, string> $options
     * @param list<string> $localNets
     */
    private function transport(string $name, array $options, array $localNets): string
    {
        $out = '[' . $name . "]\n";
        foreach ($options as $key => $value) {
            $out .= "{$key}={$value}\n";
        }
        foreach ($localNets as $net) {
            $out .= "local_net={$net}\n";
        }

        return $out . "\n";
    }

    /**
     * Wird innerhalb von [general] der Grund-rtp.conf eingebunden.
     *
     * @param array<string, string> $settings
     */
    private function rtp(array $settings): string
    {
        $start = (int) ($settings['rtp_port_start'] ?? 10000);
        $end = (int) ($settings['rtp_port_end'] ?? 20000);
        if ($start < 1024 || $end > 65535 || $end - $start < 100) {
            [$start, $end] = [10000, 20000];
        }

        $out = self::HEADER
            . "rtpstart={$start}\n"
            . "rtpend={$end}\n"
            . "strictrtp=yes\n"
            . "icesupport=yes\n";
        // Hinter NAT: öffentliche Adresse per STUN als ICE-Kandidat anbieten,
        // sonst hören Browser außerhalb des LANs (Smartphone im Mobilfunk) nichts
        $stun = NetworkSettings::stunServer($settings);
        if ($stun !== null) {
            $out .= "stunaddr={$stun}\n";
        }

        return $out;
    }

    private function path(string $path): string
    {
        if (!preg_match('#^/[A-Za-z0-9_./-]+$#', $path)) {
            throw new InvalidArgumentException("Ungültiger Pfad: {$path}");
        }

        return $path;
    }

    // --------------------------------------------------------------- Wählplan

    /**
     * @param list<array<string, mixed>> $extensions
     * @param list<array<string, mixed>> $trunks
     * @param list<array<string, mixed>> $dids
     * @param array<int, array<string, mixed>> $byId
     * @param array<string, string> $settings
     */
    private function dialplan(
        array $extensions,
        array $trunks,
        array $dids,
        array $byId,
        array $settings,
        PbxData $data,
    ): string {
        $prefix = self::outboundPrefix($settings);
        $maxCalls = max(0, (int) ($settings['max_concurrent_calls'] ?? 0));
        $out = self::HEADER . "\n";

        // --- Interne Wahl
        $out .= "[tx9-internal]\n";
        foreach ($this->emergencyNumbers as $emergency) {
            $out .= "exten => {$emergency},1,Goto(tx9-emergency,{$emergency},1)\n";
            $out .= "exten => {$prefix}{$emergency},1,Goto(tx9-emergency,{$emergency},1)\n";
        }
        foreach ($extensions as $ext) {
            $number = ConfigValue::number((string) $ext['number']);
            $out .= "exten => {$number},1,Gosub(tx9-ext-{$number},s,1)\n";
            $out .= " same => n,Hangup()\n";
        }
        $voicemail = $this->features->code(FeatureCodes::VOICEMAIL);
        $out .= "exten => {$voicemail},1,GotoIf(\$[\"\${TX9_EXTENSION}\" = \"\"]?nomailbox)\n";
        $out .= " same => n,VoiceMailMain(\${TX9_EXTENSION}@default)\n";
        $out .= " same => n,Hangup()\n";
        $out .= " same => n(nomailbox),Congestion(3)\n";
        $out .= "exten => _{$prefix}X.,1,Goto(tx9-outbound,\${EXTEN:1},1)\n";
        $out .= $this->features->internalLines();
        $out .= $this->spy->internalLines();
        $out .= FollowMeGenerator::toggleLines($this->features->code(FeatureCodes::FOLLOWME_TOGGLE));
        $out .= $this->parkConf->internalLines();
        $out .= $this->paging->internalLines();
        $out .= $this->mesh->internalLines();
        $out .= "exten => i,1,Congestion(3)\n\n";
        $out .= rtrim($this->features->localContext($extensions), "\n") . "\n" . $this->parkConf->localLines()
            . $this->paging->localLines() . $this->fax->localLines() . "\n";

        // --- Ausgehend: Einordnung
        $out .= "[tx9-outbound]\n";
        foreach (NumberClass::austrianPatterns() as $pattern => $class) {
            $out .= "exten => {$pattern},1,Set(TX9_NEED={$class->level()}) ; {$class->label()}\n";
            $out .= " same => n,Goto(tx9-route,\${EXTEN},1)\n";
        }
        $out .= "\n";

        // --- Ausgehend: Berechtigung, Limit, Trunks
        $out .= "[tx9-route]\n";
        $out .= "exten => _X.,1,GotoIf(\$[0\${TX9_PERM} < \${TX9_NEED}]?denied)\n";
        $out .= $this->restrictions->routeLines();
        if ($maxCalls > 0) {
            // NF-SEC-05: Obergrenze gleichzeitiger externer Gespräche
            $out .= " same => n,Set(GROUP()=tx9-outbound)\n";
            $out .= " same => n,GotoIf(\$[\${GROUP_COUNT(tx9-outbound)} > {$maxCalls}]?limit)\n";
        }
        $out .= " same => n,ExecIf(\$[\"\${TX9_OUTBOUND_CID}\" != \"\"]?Set(CALLERID(num)=\${TX9_OUTBOUND_CID}))\n";
        $out .= " same => n,ExecIf(\$[\"\${TX9_CLIR}\" = \"1\"]?Set(CALLERID(pres)=prohib))\n";
        if ($this->features->recordsAnything()) {
            $out .= " same => n,ExecIf(\$[\"\${TX9_RECORD}\" = \"1\"]?Gosub(tx9-record,s,1))\n";
        }
        $out .= $this->rules === [] ? $this->dialTrunks($trunks) : $this->ruleRoutes($trunks);
        $out .= " same => n(denied),NoOp(Keine Berechtigung fuer \${EXTEN})\n";
        $out .= " same => n,Congestion(3)\n";
        $out .= " same => n(limit),NoOp(Limit gleichzeitiger Gespraeche erreicht)\n";
        $out .= " same => n,Congestion(3)\n";
        if ($this->restrictions->hasOutbound()) {
            $out .= $this->restrictions->restrictedLines();
        }
        $out .= "\n";
        $out .= $this->restrictions->blockedOutContext();

        // --- Notruf
        $out .= $this->emergencyContext($data, $trunks, (string) ($settings['emergency_spool'] ?? ''));

        // --- Eingehend
        $out .= "[tx9-inbound]\n";
        $seen = [];
        $blocks = false;
        $trunksById = [];
        foreach ($trunks as $trunk) {
            $trunksById[(int) $trunk['id']] = $trunk;
        }
        foreach ($dids as $did) {
            if ((int) ($did['enabled'] ?? 1) !== 1) {
                continue;
            }
            $target = $this->features->inboundLines($did, $trunksById);
            $description = ConfigValue::text((string) $did['description']);
            $block = self::blockPattern((int) ($did['block_digits'] ?? 0));
            foreach ($this->didVariants(ConfigValue::number((string) $did['number'])) as $variant) {
                if (!isset($seen[$variant])) {
                    $seen[$variant] = true;
                    $out .= "exten => {$variant},1,NoOp(Durchwahl {$description})\n";
                    $out .= FeatureGenerator::same($target);
                }
                if ($block === null || isset($seen['_' . $variant . $block])) {
                    continue;
                }
                $seen['_' . $variant . $block] = true;
                $blocks = true;
                $out .= $this->blockLines($did, $variant, $block, $trunksById);
            }
        }
        $routed = array_values(array_filter($trunks, FeatureGenerator::hasTrunkRouting(...)));
        foreach ($routed as $trunk) {
            // Stammrufnummer ohne eigene Regel: an das Rufziel des Trunks
            $main = (string) ($trunk['main_number'] ?? '');
            if ($main === '') {
                continue;
            }
            foreach ($this->didVariants(ConfigValue::number($main)) as $variant) {
                if (!isset($seen[$variant])) {
                    $seen[$variant] = true;
                    $out .= "exten => {$variant},1,NoOp(Stammnummer " . ConfigValue::text((string) $trunk['name'])
                        . ")\n";
                    $out .= ' same => n,Goto(tx9-trunk-in,trunk' . (int) $trunk['id'] . ",1)\n";
                }
            }
        }
        $toTrunk = $routed === [] ? '' : " same => n,GotoIf(\$[\${DIALPLAN_EXISTS(tx9-trunk-in,trunk\${TX9_TRUNK},1)}]"
            . "?tx9-trunk-in,trunk\${TX9_TRUNK},1)\n";
        $out .= "exten => _X.,1,NoOp(Unbekannte Durchwahl \${EXTEN})\n";
        $out .= $toTrunk;
        $out .= " same => n,Hangup(1)\n";
        $out .= "exten => _+X.,1,Goto(tx9-inbound,\${EXTEN:1},1)\n";
        $out .= "exten => s,1,NoOp(Anruf ohne Zielnummer)\n";
        $out .= $toTrunk;
        $out .= " same => n,Hangup(1)\n\n";
        if ($routed !== []) {
            // Weiterleiten an: Rufziel je Trunk mit Geschäftszeiten und Feiertagsansage
            $out .= "[tx9-trunk-in]\n";
            foreach ($routed as $trunk) {
                $rule = FeatureGenerator::trunkRule($trunk);
                $out .= 'exten => trunk' . (int) $trunk['id'] . ',1,NoOp(Trunk '
                    . ConfigValue::text((string) $trunk['name']) . ")\n";
                $out .= FeatureGenerator::same($this->features->inboundLines($rule, $trunksById));
            }
            $out .= "\n";
        }
        if ($blocks) {
            $out .= $this->blockExtensions($extensions);
        }

        // --- Je Nebenstelle
        foreach ($extensions as $ext) {
            $out .= $this->extensionContext($ext);
        }

        return $out . $this->features->contexts() . $this->parkConf->contexts() . $this->spy->contexts()
            . $this->followMe->contexts() . $this->paging->contexts() . $this->mesh->contexts()
            . $this->fax->contexts() . $this->wakeup->contexts();
    }

    /**
     * @param list<array<string, mixed>> $trunks
     */
    private function dialTrunks(array $trunks, string $number = '${EXTEN}', string $done = 'done'): string
    {
        if ($trunks === []) {
            return " same => n,NoOp(Kein Trunk eingerichtet)\n same => n,Congestion(3)\n same => n,Hangup()\n";
        }

        $out = '';
        $last = count($trunks) - 1;
        foreach ($trunks as $i => $trunk) {
            $name = self::trunkName($trunk);
            $cid = $this->optionalNumber($trunk['caller_id_number'] ?? null);
            if ($cid !== '') {
                // Standard-Anrufer-ID des Trunks, wenn die Nebenstelle keine eigene hat (F-TEL-06)
                $out .= " same => n,ExecIf(\$[\"\${TX9_OUTBOUND_CID}\" = \"\"]?Set(CALLERID(num)={$cid}))\n";
            }
            if ((int) ($trunk['record_calls'] ?? 0) === 1) {
                $out .= " same => n,Gosub(tx9-record,s,1)\n";
            }
            $out .= self::numberFormatLines((string) ($trunk['dial_format'] ?? 'national'), $number);
            $dial = ($trunk['dial_format'] ?? 'national') === 'national' ? $number : '${TX9_NUM}';
            // TX9_DIALOPT: zusätzliche Dial-Optionen, z. B. Annahme mit Taste 1 bei Follow Me
            $out .= " same => n,Dial(PJSIP/{$dial}@{$name},,T\${TX9_DIALOPT})\n";
            if ($i < $last) {
                // Nur bei technischem Fehler auf den nächsten Trunk ausweichen, nicht bei besetzt
                $out .= ' same => n,GotoIf($["${DIALSTATUS}" != "CHANUNAVAIL"'
                    . ' & "${DIALSTATUS}" != "CONGESTION"]?' . $done . ')' . "\n";
            }
        }
        $out .= " same => n({$done}),Hangup()\n";

        return $out;
    }

    /**
     * Rufnummernformat, das der Anbieter erwartet (Trunk-Einstellung): die
     * gewählte Nummer (0664…, 0049…, +43…) wird nach TX9_NUM umgeschrieben.
     * Kurze Nummern wie Notrufe bleiben, wie sie sind.
     */
    public static function numberFormatLines(string $format, string $number): string
    {
        $c = '${TX9_NUM:0:1}';
        $c2 = '${TX9_NUM:0:2}';

        return match ($format) {
            'e164' => " same => n,Set(TX9_NUM={$number})\n"
                . " same => n,ExecIf(\$[\"{$c2}\" = \"00\"]?Set(TX9_NUM=+\${TX9_NUM:2}))\n"
                . " same => n,ExecIf(\$[\"{$c}\" = \"0\"]?Set(TX9_NUM=+43\${TX9_NUM:1}))\n",
            'international' => " same => n,Set(TX9_NUM={$number})\n"
                . " same => n,ExecIf(\$[\"{$c}\" = \"+\"]?Set(TX9_NUM=00\${TX9_NUM:1}))\n"
                . " same => n,ExecIf(\$[\"{$c}\" = \"0\" & \"{$c2}\" != \"00\"]?Set(TX9_NUM=0043\${TX9_NUM:1}))\n",
            default => '',
        };
    }

    /**
     * Notrufe (F-TEL-07): immer erlaubt, ohne Berechtigung, Sperren,
     * ausgehende Regeln und Gesprächslimit. Je Notrufnummer eigene Trunks in
     * Reihenfolge (sonst Notruf-Trunk zuerst, dann alle), eigene Rufnummer
     * für die Leitstelle, Rufnummernunterdrückung gilt nicht. Jeder Notruf
     * wird über eine Datei in der Mail-Warteschlange gemeldet.
     *
     * @param list<array<string, mixed>> $trunks aktive Trunks nach Priorität
     */
    private function emergencyContext(PbxData $data, array $trunks, string $spool): string
    {
        $trunksById = [];
        foreach ($trunks as $trunk) {
            $trunksById[(int) $trunk['id']] = $trunk;
        }
        $notify = $spool !== '' && preg_match('#^/[A-Za-z0-9._/-]+$#', $spool) === 1;
        $out = "[tx9-emergency]\n";
        foreach ($data->emergency() as $row) {
            $number = (string) $row['number'];
            if (!in_array($number, $this->emergencyNumbers, true)) {
                continue;
            }
            $name = str_replace('$', '', ConfigValue::text((string) ($row['name'] ?? '')));
            $out .= "exten => {$number},1,NoOp(NOTRUF {$number} {$name} von \${CALLERID(num)})\n";
            if ($notify) {
                $out .= " same => n,Gosub(tx9-emergency-notify,s,1(" . (int) $row['id'] . "))\n";
            }
            $out .= $this->emergencyCallerId((string) ($row['caller_id'] ?? ''));
            $route = [];
            foreach (['trunk1_id', 'trunk2_id', 'trunk3_id', 'trunk4_id', 'trunk5_id'] as $key) {
                $id = $row[$key] ?? null;
                if ($id !== null && isset($trunksById[(int) $id])) {
                    $route[(int) $id] = $trunksById[(int) $id];
                }
            }
            // Keine Trunks eingestellt (automatisch) oder alle eingestellten deaktiviert:
            // lieber über irgendeinen Trunk als gar nicht
            $out .= $this->dialTrunks($route === [] ? $this->emergencyFirst($trunks) : array_values($route));
        }
        // Rückfall für Nummern, die nur ein anderer Kontext hierher schickt
        $out .= "exten => _X.,1,NoOp(NOTRUF \${EXTEN} von \${CALLERID(num)})\n";
        if ($notify) {
            $out .= " same => n,Gosub(tx9-emergency-notify,s,1(0))\n";
        }
        $out .= $this->emergencyCallerId('');
        $out .= $this->dialTrunks($this->emergencyFirst($trunks));
        $out .= "\n";
        if ($notify) {
            $out .= "[tx9-emergency-notify]\n";
            $out .= "exten => s,1,Set(TX9_EUID=\${FILTER(0-9.,\${UNIQUEID})})\n";
            $line = '1|${EPOCH}|${FILTER(0-9,${ARG1})}|${FILTER(0-9,${TX9_EXTENSION})}'
                . '|${FILTER(0-9+,${CALLERID(num)})}|${TX9_EUID}';
            $tmp = "{$spool}/.emergency-\${TX9_EUID}.tmp";
            $file = "{$spool}/emergency-\${TX9_EUID}.call";
            $out .= " same => n,System(echo \"{$line}\" > {$tmp} && mv -f {$tmp} {$file})\n";
            $out .= " same => n,Return()\n\n";
        }

        return $out;
    }

    private function emergencyCallerId(string $callerId): string
    {
        $out = '';
        $callerId = $this->optionalNumber($callerId);
        if ($callerId !== '') {
            $out .= " same => n,Set(TX9_OUTBOUND_CID={$callerId})\n";
        }
        $out .= " same => n,ExecIf(\$[\"\${TX9_OUTBOUND_CID}\" != \"\"]?Set(CALLERID(num)=\${TX9_OUTBOUND_CID}))\n";
        $out .= " same => n,Set(CALLERID(pres)=allowed)\n";

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $trunks
     * @return list<array<string, mixed>>
     */
    private function emergencyFirst(array $trunks): array
    {
        usort(
            $trunks,
            static fn (array $a, array $b): int => (int) $b['is_emergency_trunk'] <=> (int) $a['is_emergency_trunk'],
        );

        return $trunks;
    }

    /**
     * Stammnummer + Durchwahl, wenn die Nebenstelle in einem Durchwahlblock liegt.
     */
    public function blockCallerId(string $extension): string
    {
        foreach ($this->callerIdBlocks as $did) {
            $prefix = (string) ($did['block_prefix'] ?? '');
            if ($prefix !== '' && !str_starts_with($extension, $prefix)) {
                continue;
            }
            $dw = substr($extension, strlen($prefix));
            $digits = (int) $did['block_digits'];
            if ($dw === '' || ($digits <= 7 && strlen($dw) !== $digits)) {
                continue;
            }

            return ConfigValue::number((string) $did['number'] . $dw);
        }

        return '';
    }

    /**
     * Muster für die Durchwahl eines Blocks: 0 = kein Block, 1–7 Stellen fest,
     * sonst beliebig lang.
     */
    public static function blockPattern(int $digits): ?string
    {
        if ($digits <= 0) {
            return null;
        }

        return $digits <= 7 ? str_repeat('X', $digits) : 'X.';
    }

    /**
     * Durchwahlblock: die Ziffern nach der Stammnummer (mit Präfix) wählen die
     * gleichnamige Nebenstelle. Ohne passende Nebenstelle geht der Anruf an das
     * Ziel der Regel oder wird abgewiesen.
     *
     * @param array<string, mixed> $did
     * @param array<int, array<string, mixed>> $trunksById
     */
    private function blockLines(array $did, string $stem, string $block, array $trunksById): string
    {
        $prefix = (string) ($did['block_prefix'] ?? '');
        if ($prefix !== '') {
            $prefix = ConfigValue::number($prefix);
        }
        $offset = strlen($stem);
        $description = ConfigValue::text((string) $did['description']);
        $out = "exten => _{$stem}{$block},1,NoOp(Durchwahlblock {$description})\n";
        $out .= " same => n,Set(TX9_DW={$prefix}\${EXTEN:{$offset}})\n";
        $out .= FeatureGenerator::same($this->features->inboundPreamble($did, $trunksById));
        $out .= " same => n,GotoIf(\$[\${DIALPLAN_EXISTS(tx9-did-ext,\${TX9_DW},1)}]"
            . "?tx9-did-ext,\${TX9_DW},1)\n";
        $out .= " same => n,NoOp(Keine Nebenstelle fuer Durchwahl \${TX9_DW})\n";
        if (($did['block_unknown'] ?? 'destination') === 'reject') {
            return $out . " same => n,Hangup(1)\n";
        }

        return $out . FeatureGenerator::same($this->features->inboundRouting($did));
    }

    /**
     * Ziel der Durchwahlen aus Blöcken: jede Nebenstelle unter ihrer Nummer.
     *
     * @param list<array<string, mixed>> $extensions
     */
    private function blockExtensions(array $extensions): string
    {
        $out = "[tx9-did-ext]\n";
        foreach ($extensions as $ext) {
            $number = ConfigValue::number((string) $ext['number']);
            $out .= "exten => {$number},1,Gosub(tx9-ext-{$number},s,1)\n";
            $out .= " same => n,Hangup()\n";
        }

        return $out . "\n";
    }

    /**
     * Provider liefern die gewählte Nummer unterschiedlich: +4312345, 4312345 oder 012345.
     *
     * @return list<string>
     */
    private function didVariants(string $number): array
    {
        $variants = [$number];
        if (str_starts_with($number, '+')) {
            $plain = substr($number, 1);
            $variants[] = $plain;
            if (str_starts_with($plain, '43')) {
                $variants[] = '0' . substr($plain, 2);
            }
        }

        return array_values(array_unique($variants));
    }

    /**
     * Ausgehende Regeln (F-TEL-08): der Reihe nach prüfen, die erste passende
     * schreibt die Nummer um und wählt über ihre Trunks.
     *
     * @param list<array<string, mixed>> $trunks aktive Trunks
     */
    private function ruleRoutes(array $trunks): string
    {
        $byId = [];
        foreach ($trunks as $trunk) {
            $byId[(int) $trunk['id']] = $trunk;
        }
        $out = " same => n,Set(TX9_LEN=\${LEN(\${EXTEN})})\n";
        $bodies = '';
        foreach ($this->rules as $rule) {
            $id = (int) $rule['id'];
            $conditions = [];
            $prefixes = array_filter(
                explode(',', (string) $rule['prefixes']),
                static fn (string $p): bool => ctype_digit($p),
            );
            if ($prefixes !== []) {
                $conditions[] = '${REGEX("^(' . implode('|', $prefixes) . ')" ${EXTEN})}';
            }
            if ((int) $rule['min_length'] > 0) {
                $conditions[] = '${TX9_LEN} >= ' . (int) $rule['min_length'];
            }
            if ((int) $rule['max_length'] > 0) {
                $conditions[] = '${TX9_LEN} <= ' . (int) $rule['max_length'];
            }
            $out .= ' same => n,GotoIf($[' . ($conditions === [] ? '1' : implode(' & ', $conditions)) . "]?rule{$id})"
                . ' ; ' . ConfigValue::text((string) $rule['name']) . "\n";

            $ruleTrunks = [];
            foreach (['trunk1_id', 'trunk2_id', 'trunk3_id'] as $key) {
                if ($rule[$key] !== null && isset($byId[(int) $rule[$key]])) {
                    $ruleTrunks[] = $byId[(int) $rule[$key]];
                }
            }
            $prepend = preg_match('/^\+?[0-9]{0,15}$/', (string) $rule['prepend']) ? (string) $rule['prepend'] : '';
            $strip = max(0, (int) $rule['strip_digits']);
            $bodies .= " same => n(rule{$id}),Set(TX9_DIAL={$prepend}\${EXTEN:{$strip}})\n";
            $cid = $this->optionalNumber($rule['caller_id'] ?? null);
            if ($cid !== '') {
                $bodies .= " same => n,Set(TX9_OUTBOUND_CID={$cid})\n same => n,Set(CALLERID(num)={$cid})\n";
            }
            $bodies .= $this->dialTrunks($ruleTrunks, '${TX9_DIAL}', "done{$id}");
        }
        $out .= " same => n,NoOp(Keine passende ausgehende Regel)\n same => n,Congestion(3)\n same => n,Hangup()\n";

        return $out . $bodies;
    }

    /**
     * @param array<string, mixed> $ext
     */
    private function extensionContext(array $ext): string
    {
        $number = ConfigValue::number((string) $ext['number']);
        $timeout = max(5, min(120, (int) ($ext['ring_timeout_seconds'] ?? 20)));
        $mailbox = $this->hasMailbox($ext);
        $permission = NumberClass::tryFrom((string) $ext['outbound_permission']) ?? NumberClass::Internal;

        $forward = static function (?string $target, string $label) use ($number): ?string {
            if ($target === null || $target === '') {
                return null;
            }
            ConfigValue::number($target);

            return "Dial(Local/{$target}@tx9-forward-{$number}/n,,T) ; {$label}";
        };
        $always = $forward($ext['forward_always'] ?? null, 'Umleitung sofort');
        $busy = $forward($ext['forward_busy'] ?? null, 'Umleitung bei besetzt');
        $noAnswer = $forward($ext['forward_no_answer'] ?? null, 'Umleitung bei Nichtmelden');
        $unavailable = $forward($ext['forward_unavailable'] ?? null, 'Umleitung bei Nichterreichbarkeit');

        $out = "[tx9-ext-{$number}] ; " . ConfigValue::text((string) $ext['display_name']) . "\n";
        $out .= "exten => s,1,NoOp(Nebenstelle {$number})\n";
        if ((int) ($ext['do_not_disturb'] ?? 0) === 1) {
            $out .= " same => n,Goto(busy)\n";
        } else {
            // Status aus dem Webclient (F-WC-12, F-WC-13), gilt ohne Neuladen:
            // „Nicht stören“ wie besetzt, Abwesend/Mittag/Dienstreise zum eigenen Ziel, falls gesetzt.
            $out .= " same => n,Set(TX9_STATUS=\${DB(tx9-status/{$number})})\n";
            $out .= " same => n,GotoIf(\$[\"\${TX9_STATUS}\" = \"dnd\"]?busy)\n";
            // Per Funktionscode am Telefon gesetzt: Nicht stören, Rufumleitung
            $out .= " same => n,GotoIf(\$[\${DB_EXISTS(tx9/dnd/{$number})}]?busy)\n";
            $out .= " same => n,GotoIf(\$[\${DB_EXISTS(tx9/cf/{$number})}]?phonefwd)\n";
            $out .= " same => n,Set(TX9_AWAY=\${DB(tx9-away/{$number})})\n";
            $out .= " same => n,GotoIf(\$[\"\${TX9_STATUS}\" != \"\" & \"\${TX9_AWAY}\" != \"\"]?away)\n";
        }
        if ((int) ($ext['do_not_disturb'] ?? 0) !== 1 && $always !== null) {
            $out .= " same => n,{$always}\n same => n,Return()\n";
        }
        if ((int) ($ext['recording_enabled'] ?? 0) === 1) {
            $out .= " same => n,Gosub(tx9-record,s,1)\n";
        }
        if ($this->followMe->active($ext)) {
            $out .= $this->followMe->lines($ext, $timeout);
        }
        $out .= ' same => n,Dial(' . self::dialTarget($ext) . ",{$timeout},t)\n";
        $out .= " same => n,GotoIf(\$[\"\${DIALSTATUS}\" = \"BUSY\"]?busy)\n";
        $out .= " same => n,GotoIf(\$[\"\${DIALSTATUS}\" = \"CHANUNAVAIL\"]?unavailable)\n";
        $out .= " same => n(noanswer),NoOp(Nicht gemeldet)\n";
        $out .= $this->fallback($noAnswer, $mailbox, $number, 'u');
        $out .= " same => n(busy),NoOp(Besetzt oder nicht stoeren)\n";
        $out .= $this->fallback($busy, $mailbox, $number, 'b', busyTone: true);
        $out .= " same => n(unavailable),NoOp(Nicht erreichbar)\n";
        $out .= $this->fallback($unavailable, $mailbox, $number, 'u');
        if ((int) ($ext['do_not_disturb'] ?? 0) !== 1) {
            $out .= " same => n(away),NoOp(Abwesend: \${TX9_STATUS})\n";
            $out .= " same => n,Dial(Local/\${FILTER(0123456789+,\${TX9_AWAY})}@tx9-forward-{$number}/n,,T)\n";
            $out .= " same => n,Return()\n";
            $out .= " same => n(phonefwd),NoOp(Umleitung per Telefon)\n";
            $out .= " same => n,Dial(Local/\${FILTER(0123456789,\${DB_RESULT})}@tx9-forward-{$number}/n,,T)\n";
            $out .= " same => n,Return()\n";
        }
        $out .= "\n";

        // Umleitungen nach außen wählen mit der Berechtigung des Umleitenden.
        $out .= "[tx9-forward-{$number}]\n";
        $out .= "exten => _X.,1,Set(TX9_PERM={$permission->level()})\n";
        $cid = $this->optionalNumber($ext['outbound_caller_id'] ?? null) ?: $this->blockCallerId($number);
        $out .= " same => n,Set(TX9_OUTBOUND_CID={$cid})\n";
        if ($this->restrictions->hasOutbound()) {
            $out .= " same => n,Set(TX9_EXEMPT=" . $this->restrictions->exemptVar((int) ($ext['id'] ?? 0)) . ")\n";
        }
        $out .= " same => n,Goto(tx9-internal,\${EXTEN},1)\n\n";

        return $out;
    }

    private function fallback(
        ?string $forward,
        bool $mailbox,
        string $number,
        string $vmFlag,
        bool $busyTone = false,
    ): string {
        if ($forward !== null) {
            return " same => n,{$forward}\n same => n,Return()\n";
        }
        if ($mailbox) {
            return " same => n,VoiceMail({$number}@default,{$vmFlag})\n same => n,Return()\n";
        }

        return $busyTone ? " same => n,Busy(10)\n same => n,Return()\n" : " same => n,Return()\n";
    }

    // -------------------------------------------------------------- Voicemail

    /**
     * Mailboxen; mit eingerichtetem E-Mail-Versand (voicemail_mail = 1) gehen neue
     * Sprachnachrichten als Anhang an die E-Mail-Adresse der Nebenstelle, sofern
     * die Nebenstelle es nicht abgeschaltet hat (voicemail_email).
     *
     * @param list<array<string, mixed>> $extensions
     * @param array<string, string> $settings
     */
    private function voicemail(array $extensions, array $settings = []): string
    {
        $general = ($settings['voicemail_mail'] ?? '0') === '1' ? $this->voicemailMail($settings) : '';
        $mail = $general !== '';
        $out = self::HEADER . "\n" . $general . "[default]\n";
        foreach ($extensions as $ext) {
            if (!$this->hasMailbox($ext)) {
                continue;
            }
            // Je Nebenstelle abschaltbar (Admin oder Webclient); fehlt die Spalte, wie bisher an
            $wanted = $mail && (int) ($ext['voicemail_email'] ?? 1) === 1;
            $email = $wanted ? (string) ($ext['email'] ?? '') : '';
            if ($email !== '' && !MailSettings::isAddress($email)) {
                $email = '';
            }
            // Löschen nach dem Versand nur, wenn die Nachricht wirklich per E-Mail hinausgeht
            $delete = $email !== '' && (int) ($ext['voicemail_email_delete'] ?? 0) === 1 ? 'yes' : 'no';
            $out .= sprintf(
                // WAV (PCM) statt des kleineren WAV49 (GSM), das nicht jedes Smartphone abspielt;
                // attachfmt wirkt nur je Mailbox, nicht in [general]
                "%s => %s,%s,%s,,attach=yes|" . ($email !== '' ? 'attachfmt=wav|' : '') . "delete={$delete}\n",
                ConfigValue::number((string) $ext['number']),
                (string) $ext['voicemail_pin'],
                str_replace(',', ' ', ConfigValue::text((string) $ext['display_name'])),
                str_replace([',', '|'], '', $email),
            );
        }

        return $out;
    }

    /**
     * Versand über bin/tx9-sendmail in die Warteschlange von TX9; Absender
     * und Texte aus Einstellungen > E-Mail bzw. der Standardsprache.
     *
     * @param array<string, string> $settings
     */
    private function voicemailMail(array $settings): string
    {
        $from = (string) ($settings['mail_from'] ?? '');
        $command = (string) ($settings['mail_command'] ?? '');
        if (!MailSettings::isAddress($from) || !preg_match('#^[A-Za-z0-9._/ =-]+$#', $command)) {
            return '';
        }
        $name = ConfigValue::text((string) ($settings['mail_from_name'] ?? ''));
        if (($settings['default_language'] ?? '') === 'en') {
            $subject = 'New voicemail from ${VM_CALLERID}';
            $body = 'Hello ${VM_NAME},\n\nyou have a new voicemail (${VM_DUR}) from ${VM_CALLERID},'
                . ' received ${VM_DATE} in mailbox ${VM_MAILBOX}.\n\nThe message is attached and can also'
                . ' be played in the web client.\n\n' . ($name !== '' ? $name : 'TX9') . '\n';
            $date = '%Y-%m-%d %H:%M';
        } else {
            $subject = 'Neue Sprachnachricht von ${VM_CALLERID}';
            $body = 'Hallo ${VM_NAME},\n\nSie haben eine neue Sprachnachricht (${VM_DUR}) von ${VM_CALLERID}'
                . ' erhalten, am ${VM_DATE} in der Mailbox ${VM_MAILBOX}.\n\nDie Nachricht ist angehängt und'
                . ' auch im Webclient abrufbar.\n\n' . ($name !== '' ? $name : 'TX9') . '\n';
            $date = '%d.%m.%Y %H:%M';
        }

        // (+) ergänzt die Sektion [general] aus /etc/asterisk/voicemail.conf
        return "[general](+)\n"
            . "serveremail={$from}\n"
            . ($name !== '' ? "fromstring={$name}\n" : '')
            . "mailcmd={$command}\n"
            . "charset=UTF-8\n"
            . "emaildateformat={$date}\n"
            . "emailsubject={$subject}\n"
            . "emailbody={$body}\n\n";
    }

    /**
     * @param array<string, mixed> $ext
     */
    private function hasMailbox(array $ext): bool
    {
        return (int) ($ext['voicemail_enabled'] ?? 0) === 1
            && preg_match('/^[0-9]{4,12}$/', (string) ($ext['voicemail_pin'] ?? '')) === 1;
    }

    private function optionalNumber(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return $value === '' ? '' : ConfigValue::number($value);
    }

    /**
     * @param array<string, string> $options
     * @param list<string> $setVars
     */
    private function section(string $name, array $options, array $setVars = []): string
    {
        if (($options['type'] ?? '') === 'endpoint' && !isset($options['language'])) {
            // Jeder Kanal (Telefon, Webclient, Smartphone, Trunk, Standort, Knoten) spricht die Ansagesprache
            $options['language'] = $this->language;
        }
        $out = '[' . ConfigValue::identifier($name) . "]\n";
        foreach ($options as $key => $value) {
            $out .= "{$key}={$value}\n";
        }
        foreach ($setVars as $var) {
            $out .= "set_var={$var}\n";
        }

        return $out . "\n";
    }
}
