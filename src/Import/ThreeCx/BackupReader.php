<?php

declare(strict_types=1);

namespace Cenx\Import\ThreeCx;

use DOMDocument;
use InvalidArgumentException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Liest eine 3CX-Sicherung (Version 18, ZIP mit <Nummer>Db.xml) und macht daraus
 * einen neutralen Schnappschuss: nur die Daten, die CENX übernehmen kann, plus
 * Zählwerte für den Bericht über alles, was nicht übertragbar ist.
 *
 * Ansagen, auf die Sprachmenüs oder Mailboxen verweisen, werden in $audioDir
 * entpackt; der Schnappschuss nennt nur den Dateinamen darin.
 *
 * Die Sicherung ist fremde Eingabe: keine DTD, keine externen Entitäten,
 * Größen begrenzt, Dateinamen im Archiv werden nie als Pfad benutzt.
 */
final class BackupReader
{
    public const MAX_XML_BYTES = 64 * 1024 * 1024;
    public const MAX_AUDIO_BYTES = 15 * 1024 * 1024;

    /** Mitglieder der 3CX-Standardgruppe, unter diesem Namen in CENX */
    public const DEFAULT_GROUP = '__DEFAULT__';

    private ZipArchive $zip;

    /** @var array<string, string> Zip-Eintrag (klein geschrieben) => Originalname */
    private array $entries = [];

    /** @var array<string, string> Zip-Eintrag => Datei in $audioDir */
    private array $extracted = [];

    public function __construct(private readonly ?string $audioDir = null)
    {
    }

    /**
     * @return array<string, mixed> Schnappschuss (siehe docs/import-3cx.md)
     */
    public function read(string $zipFile): array
    {
        $this->zip = new ZipArchive();
        if ($this->zip->open($zipFile, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException(t('Die Datei ist kein ZIP-Archiv.'));
        }
        try {
            for ($i = 0; $i < $this->zip->numFiles; $i++) {
                $name = (string) $this->zip->getNameIndex($i);
                $this->entries[strtolower(str_replace('\\', '/', $name))] = $name;
            }
            $xmlEntry = null;
            foreach ($this->entries as $lower => $name) {
                if (preg_match('/^[0-9]*db\.xml$/', $lower) === 1) {
                    $xmlEntry = $name;
                    break;
                }
            }
            if ($xmlEntry === null) {
                throw new InvalidArgumentException(
                    t('Im Archiv fehlt die Konfiguration (…Db.xml). Ist das eine 3CX-Sicherung?'),
                );
            }
            $stat = $this->zip->statName($xmlEntry);
            if ($stat === false || $stat['size'] > self::MAX_XML_BYTES) {
                throw new InvalidArgumentException(t('Die Konfiguration im Archiv ist zu groß.'));
            }
            $xml = (string) $this->zip->getFromName($xmlEntry, self::MAX_XML_BYTES);

            return $this->parse($xml);
        } finally {
            $this->zip->close();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function parse(string $xml): array
    {
        $xml = (string) preg_replace('/^\xEF\xBB\xBF/', '', $xml);
        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$ok || $dom->doctype !== null || $dom->documentElement?->nodeName !== 'PhoneSystem') {
            throw new InvalidArgumentException(t('Die Konfiguration im Archiv ist keine gültige 3CX-Datei.'));
        }
        $root = simplexml_import_dom($dom);
        if (!$root instanceof SimpleXMLElement) {
            throw new InvalidArgumentException(t('Die Konfiguration im Archiv ist keine gültige 3CX-Datei.'));
        }

        $version = self::text($root->header->version);
        if ($version !== '' && !str_starts_with($version, '18.') && !str_starts_with($version, '16.')) {
            throw new InvalidArgumentException(t(
                'Diese Sicherung stammt von 3CX {version}. Unterstützt werden Sicherungen von Version 18.',
                ['version' => $version],
            ));
        }

        $parameters = [];
        foreach ($root->Parameters->Parameter ?? [] as $p) {
            $parameters[self::text($p->Name)] = self::text($p->Value);
        }
        $tenant = $root->Tenants->Tenant ?? null;
        if (!$tenant instanceof SimpleXMLElement || $tenant->getName() === '') {
            throw new InvalidArgumentException(t('Die Sicherung enthält keine Anlage (Tenant).'));
        }
        $dn = $tenant->DN;

        return [
            'format' => 1,
            'version' => $version,
            'country_code' => preg_match('/^[0-9]{1,3}$/', $parameters['COUNTRYCODE'] ?? '') === 1
                ? $parameters['COUNTRYCODE'] : '43',
            'feature_codes' => array_filter([
                'park' => $parameters['PARK'] ?? '',
                'unpark' => $parameters['UNPARK'] ?? '',
                'pickup' => $parameters['PICKUP'] ?? '',
                'voicemail' => $parameters['VMAIL'] ?? '',
                'profile' => $parameters['DIALCODEPROFILE'] ?? '',
                'intercom' => $parameters['INTERCOM'] ?? '',
                'hotdesking' => $parameters['HOTDESKING_DIALCODE'] ?? '',
            ], static fn (string $v): bool => $v !== ''),
            'extensions' => $this->extensions($dn),
            'groups' => $this->groups($tenant),
            'ring_groups' => $this->ringGroups($dn),
            'queues' => $this->queues($dn),
            'ivrs' => $this->ivrs($dn),
            'trunks' => $this->trunks($root, $dn),
            'inbound' => $this->inbound($dn),
            'outbound' => $this->outbound($tenant),
            'contacts' => $this->contacts($tenant),
            'info' => $this->info($root, $tenant, $parameters),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extensions(SimpleXMLElement $dn): array
    {
        $list = [];
        foreach ($dn->Extension ?? [] as $e) {
            $number = self::text($e->Number);
            $props = self::properties($e);
            $forwards = [];
            $otherProfiles = 0;
            foreach ($e->FwdProfiles->FwdProfile ?? [] as $profile) {
                if (self::text($profile->Name) !== 'Available') {
                    $otherProfiles += self::destination($profile->AwayRoute->External->AllHours ?? null)['to']
                        !== 'VoiceMail' ? 1 : 0;
                    continue;
                }
                $route = $profile->AvailableRoute;
                $forwards = [
                    'no_answer' => self::destination($route->NoAnswer->AllCalls ?? null),
                    'busy' => self::destination($route->Busy->AllCalls ?? null),
                    'unavailable' => self::destination($route->NotRegistered->AllCalls ?? null),
                ];
            }
            $phones = [];
            foreach ($e->PhoneDevices->PhoneDevice ?? [] as $device) {
                $phones[] = [
                    'mac' => strtolower((string) preg_replace('/[^0-9A-Fa-f]/', '', self::text($device->MAC))),
                    'model' => self::text($device->ProvisioningFilename2),
                    'template' => self::text($device->TemplateFilename),
                ];
            }
            $greeting = $this->greeting($number);
            $list[] = [
                'number' => $number,
                'first_name' => self::text($e->FirstName),
                'last_name' => self::text($e->LastName),
                'email' => self::text($e->EmailAddress),
                'enabled' => self::bool($e->Enabled, true),
                'voicemail' => self::bool($e->VMEnabled, true),
                'voicemail_pin' => self::text($e->VMPIN),
                'record' => self::bool($e->RecordCalls),
                'caller_id' => self::text($e->OutboundCallerID),
                'mobile' => $props['MOBILENUMBER'] ?? '',
                'ring_timeout' => (int) self::text($e->NoAnswerTimeout),
                'forwards' => $forwards,
                'custom_profiles' => $otherProfiles,
                'greeting' => $greeting,
                'phones' => $phones,
            ];
        }

        return $list;
    }

    /**
     * @return list<array{name: string, members: list<string>}>
     */
    private function groups(SimpleXMLElement $tenant): array
    {
        $list = [];
        foreach ($tenant->Groups->Group ?? [] as $g) {
            $members = [];
            foreach ($g->Members->Member ?? [] as $m) {
                $members[] = (string) $m['DN'];
            }
            $list[] = ['name' => self::text($g->Name), 'members' => $members];
        }

        return $list;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ringGroups(SimpleXMLElement $dn): array
    {
        $list = [];
        foreach ($dn->RingGroup ?? [] as $r) {
            $members = [];
            foreach ($r->Members->Member ?? [] as $m) {
                $members[] = (string) $m['DN'];
            }
            $list[] = [
                'number' => self::text($r->Number),
                'name' => self::text($r->Name),
                'strategy' => self::text($r->RingStrategy),
                'ring_time' => (int) self::text($r->RingTime),
                'members' => $members,
                'fallback' => self::destination($r->Destination ?? null),
            ];
        }

        return $list;
    }

    /**
     * Warteschlangen: Aufbau aus der 3CX-Oberfläche übernommen; Mitglieder
     * stehen je nach Version unter Agents oder Members.
     *
     * @return list<array<string, mixed>>
     */
    private function queues(SimpleXMLElement $dn): array
    {
        $list = [];
        foreach ($dn->Queue ?? [] as $q) {
            $members = [];
            foreach ([$q->Agents, $q->Members] as $container) {
                foreach ($container?->children() ?? [] as $m) {
                    $member = (string) ($m['DN'] ?? '') ?: self::text($m->Number ?? null);
                    if ($member !== '') {
                        $members[] = $member;
                    }
                }
            }
            $list[] = [
                'number' => self::text($q->Number),
                'name' => self::text($q->Name),
                'strategy' => self::text($q->PollingStrategy),
                'ring_time' => (int) self::text($q->RingTimeout),
                'max_wait' => (int) self::text($q->MasterTimeout),
                'wrapup' => (int) self::text($q->WrapUpTime),
                'members' => array_values(array_unique($members)),
                'fallback' => self::destination($q->NoAnswerDestination ?? $q->Destination ?? null),
            ];
        }

        return $list;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ivrs(SimpleXMLElement $dn): array
    {
        $list = [];
        foreach ($dn->IVR ?? [] as $ivr) {
            $number = self::text($ivr->Number);
            $props = self::properties($ivr);
            $options = [];
            foreach ([$ivr->Forwards, $ivr->IVRForwards] as $container) {
                foreach ($container?->children() ?? [] as $f) {
                    $digit = self::text($f->Number);
                    if (preg_match('/^[0-9*#]$/', $digit) !== 1) {
                        continue;
                    }
                    $options[] = ['digit' => $digit, 'destination' => self::destination($f)];
                }
            }
            $prompt = self::text($ivr->PromptFilename);
            $system = ($props['PINPROTECTIONIVR'] ?? '') === '1' || $number === 'QCB';
            $list[] = [
                'number' => $number,
                'name' => self::text($ivr->Name),
                'holiday' => ($props['ENABLE_HOLIDAYSERVICEIVR'] ?? '') === '1',
                'system' => $system,
                'prompt' => $prompt,
                'prompt_file' => $system ? null : $this->extractAudio($prompt, [$number]),
                'timeout' => (int) self::text($ivr->Timeout),
                'timeout_destination' => [
                    'to' => self::text($ivr->TimeoutForwardType),
                    'dn' => self::text($ivr->TimeoutForwardDN ?? null)
                        ?: (string) ($ivr->TimeoutForwardDestination->Internal['DN'] ?? ''),
                    'external' => self::text($ivr->TimeoutForwardDestination->External ?? null),
                ],
                'options' => $options,
            ];
        }

        return $list;
    }

    /**
     * Provider (VoipProvider) und ihre Leitung (ExternalLine) zusammengeführt.
     * Die Brücke für 3CX-Webmeetings ist kein SIP-Trunk und fehlt hier.
     *
     * @return list<array<string, mixed>>
     */
    private function trunks(SimpleXMLElement $root, SimpleXMLElement $dn): array
    {
        $providers = [];
        foreach ($root->Gateways->children() ?? [] as $gw) {
            $name = self::text($gw->Name);
            $providers[$name] = $gw;
        }
        $list = [];
        foreach ($dn->ExternalLine ?? [] as $line) {
            $gatewayName = self::text($line->Gateway);
            $gw = $providers[$gatewayName] ?? null;
            if ($gw === null || $gw->getName() !== 'VoipProvider' && self::text($gw->Type) === 'BridgeMaster') {
                continue;
            }
            $codecs = [];
            foreach ($gw->Codecs->children() ?? [] as $codec) {
                $codecs[] = (string) ($codec['RFCName'] ?? '') ?: self::text($codec->RFCName ?? null);
            }
            $dids = array_values(array_filter(array_map(
                'trim',
                explode(',', self::text($line->DIDNumbers)),
            ), static fn (string $d): bool => $d !== ''));
            $list[] = [
                'name' => $gatewayName,
                'line' => self::text($line->Number),
                'type' => $gw->getName() === 'VoipProvider' ? 'provider' : 'gateway',
                'template' => self::text($gw->TemplateFilename),
                'host' => self::text($gw->Host),
                'port' => (int) self::text($gw->Port),
                'proxy' => self::text($gw->ProxyHost),
                'proxy_port' => (int) self::text($gw->ProxyPort),
                'register' => self::text($gw->RequireRegistrationFor) !== 'Nothing',
                'username' => self::text($line->AuthID),
                'secret' => self::text($line->AuthPassword),
                'caller_id' => self::text($line->OutboundCallerID),
                'main_number' => self::text($line->ExternalNumber),
                'dids' => $dids,
                'channels' => (int) self::text($line->SimultaneousCalls),
                'codecs' => array_values(array_filter($codecs)),
                'srtp' => !in_array(self::text($gw->SRTPMode), ['', 'SRTPDisabled'], true),
            ];
        }

        return $list;
    }

    /**
     * Eingehende Regeln je Leitung.
     *
     * @return list<array<string, mixed>>
     */
    private function inbound(SimpleXMLElement $dn): array
    {
        $list = [];
        foreach ($dn->ExternalLine ?? [] as $line) {
            foreach ($line->RoutingRules->ExternalLineRule ?? [] as $rule) {
                $condition = (string) ($rule->Conditions->Condition['Type'] ?? '');
                $dest = $rule->ForwardDestinations;
                $list[] = [
                    'trunk' => self::text($line->Gateway),
                    'condition' => $condition,
                    'did' => self::text($rule->Data),
                    'call_type' => (string) ($rule->Conditions->CallType['Type'] ?? 'AllCalls'),
                    'office' => self::destination($dest->OfficeHoursDestination ?? null),
                    'closed' => self::destination($dest->OutOfOfficeHoursDestination ?? null),
                    'holiday' => self::destination($dest->HolidaysDestination ?? null),
                    'use_closed' => self::bool($dest->AlterDestinationDuringOutOfOfficeHours),
                    'use_holiday' => self::bool($dest->AlterDestinationDuringHolidays),
                ];
            }
        }

        return $list;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function outbound(SimpleXMLElement $tenant): array
    {
        $list = [];
        foreach ($tenant->OutboundRules->OutboundRule ?? [] as $rule) {
            $routes = [];
            foreach ($rule->OutboundRoutes->OutboundRoute ?? [] as $route) {
                $gateway = self::text($route->Gateway);
                if ($gateway === '') {
                    continue;
                }
                $routes[] = [
                    'gateway' => $gateway,
                    'strip' => (int) self::text($route->StripDigits),
                    'prepend' => self::text($route->Prepend),
                ];
            }
            $list[] = [
                'name' => self::text($rule->Name),
                'priority' => (int) self::text($rule->Priority),
                'prefixes' => array_values(array_filter(array_map(
                    'trim',
                    explode(',', self::text($rule->Prefix)),
                ), static fn (string $p): bool => $p !== '')),
                'lengths' => self::text($rule->NumberLengthRanges),
                'restricted' => self::text($rule->DNRanges) !== '' || count($rule->DNRanges->children() ?? []) > 0
                    || count($rule->DNGroups->children() ?? []) > 0
                    || count($rule->ExternalLines->children() ?? []) > 0,
                'routes' => $routes,
            ];
        }

        return $list;
    }

    /**
     * Firmentelefonbuch (in 3CX v18 meist leer im Export, dann nur Zählwert).
     *
     * @return list<array<string, string>>
     */
    private function contacts(SimpleXMLElement $tenant): array
    {
        $list = [];
        foreach ($tenant->PhoneBookEntries->children() ?? [] as $entry) {
            $list[] = [
                'first_name' => self::text($entry->FirstName ?? null),
                'last_name' => self::text($entry->LastName ?? null),
                'company' => self::text($entry->CompanyName ?? null) ?: self::text($entry->Company ?? null),
                'phone_business' => self::text($entry->PhoneNumber ?? null) ?: self::text($entry->Business ?? null),
                'phone_mobile' => self::text($entry->Mobile ?? null) ?: self::text($entry->MobileNumber ?? null),
                'phone_other' => self::text($entry->Home ?? null) ?: self::text($entry->Other ?? null),
                'email' => self::text($entry->Email ?? null) ?: self::text($entry->EmailAddress ?? null),
            ];
        }

        return array_values(array_filter(
            $list,
            static fn (array $c): bool => ($c['phone_business'] . $c['phone_mobile'] . $c['phone_other']) !== '',
        ));
    }

    /**
     * Zählwerte für den Bericht. Bewusst keine Inhalte (Gespräche, Chats, Schlüssel).
     *
     * @param array<string, string> $parameters
     * @return array<string, int|string|bool>
     */
    private function info(SimpleXMLElement $root, SimpleXMLElement $tenant, array $parameters): array
    {
        $count = function (string $prefix): int {
            $n = 0;
            foreach (array_keys($this->entries) as $name) {
                if (str_starts_with($name, $prefix) && !str_ends_with($name, '/')) {
                    $n++;
                }
            }

            return $n;
        };
        $csvRows = function (string $entry): int {
            $name = $this->entries[$entry] ?? null;
            if ($name === null) {
                return 0;
            }
            $stat = $this->zip->statName($name);
            if ($stat === false || $stat['size'] === 0) {
                return 0;
            }
            $stream = $this->zip->getStream($name);
            if ($stream === false) {
                return 0;
            }
            $lines = 0;
            while (!feof($stream)) {
                $lines += substr_count((string) fread($stream, 65536), "\n");
            }
            fclose($stream);

            return max(0, $lines - 1);
        };
        $dn = $tenant->DN;

        return [
            'calls' => $csvRows('dbtables/cl_calls.csv'),
            'chat_messages' => $csvRows('dbtables/chat_message.csv'),
            'recordings' => $csvRows('dbtables/recordings.csv'),
            'chat_files' => $count('chatfiles/'),
            'certificates' => $count('certificates/'),
            'denied_ips' => count($root->DeniedIPs->children() ?? []),
            'mail_server' => self::text($root->mailSettings->mailServerHost ?? null) !== '',
            'fqdn' => self::text($root->fqdn->externalFqdn ?? null) !== '',
            'license' => self::text($root->license->licensekey ?? null) !== '',
            'parking_slots' => count($dn->ParkExtension ?? []) > 0
                ? (int) ($parameters['SHAREDPARKINGCOUNT'] ?? 0) : 0,
            'conference_number' => self::text($dn->ConferencePlaceExtension->Number ?? null),
            'fax_number' => self::text($dn->FaxExtension->Number ?? null),
            'special_menu' => self::text($dn->SpecialMenu->Number ?? null),
            'office_hours' => self::hoursDefined($tenant),
            'holidays' => count($tenant->OfficeHolidays->children() ?? []),
            'blf_phones' => $count('provisioning/'),
            'language' => $parameters['LANGUAGE'] ?? '',
            'codecs' => trim($parameters['MS_EXTERNAL_CODEC_LIST'] ?? ''),
            'phonebook_entries' => count($tenant->PhoneBookEntries->children() ?? []),
        ];
    }

    private static function hoursDefined(SimpleXMLElement $tenant): bool
    {
        $hours = $tenant->Hours;

        return $hours !== null && count($hours->children() ?? []) > 0;
    }

    /**
     * Ziel aus <To>…</To><Internal DN="…"/> bzw. <External>…</External>.
     *
     * @return array{to: string, dn: string, external: string}
     */
    private static function destination(?SimpleXMLElement $node): array
    {
        if ($node === null || $node->getName() === '') {
            return ['to' => 'None', 'dn' => '', 'external' => ''];
        }
        $to = self::text($node->To ?? null) ?: self::text($node->ForwardType ?? null);
        $dn = (string) ($node->Internal['DN'] ?? '') ?: self::text($node->ForwardDN ?? null);
        $external = self::text($node->External ?? null) ?: self::text($node->ExternalNumber ?? null)
            ?: self::text($node->CustomData ?? null);

        return ['to' => $to === '' ? 'None' : $to, 'dn' => $dn, 'external' => $external];
    }

    /**
     * Mailbox-Begrüßung einer Nebenstelle (vmailprompts/<nr>/greetings.xml).
     */
    private function greeting(string $number): ?string
    {
        if (preg_match('/^[0-9]{1,10}$/', $number) !== 1) {
            return null;
        }
        $entry = $this->entries['vmailprompts/' . $number . '/greetings.xml'] ?? null;
        if ($entry === null) {
            return null;
        }
        $xml = (string) $this->zip->getFromName($entry, 65536);
        if (preg_match('/<greeting\b[^>]*profile="default"[^>]*file="([^"<>]+)"/i', $xml, $m) !== 1) {
            return null;
        }

        return $this->extractAudio(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1), [$number]);
    }

    /**
     * Sucht eine Ansage im Archiv (zuerst im Ordner der Nummer) und entpackt sie.
     *
     * @param list<string> $folders Nummern, deren vmailprompts-Ordner zuerst durchsucht wird
     * @return string|null Dateiname in $audioDir
     */
    private function extractAudio(string $file, array $folders): ?string
    {
        $file = strtolower(basename(str_replace('\\', '/', trim($file))));
        if ($file === '' || !str_ends_with($file, '.wav')) {
            return null;
        }
        $candidates = [];
        foreach ($folders as $folder) {
            $candidates[] = 'vmailprompts/' . strtolower($folder) . '/' . $file;
        }
        $candidates[] = 'httpprompts/' . $file;
        $entry = null;
        foreach ($candidates as $candidate) {
            if (isset($this->entries[$candidate])) {
                $entry = $this->entries[$candidate];
                break;
            }
        }
        if ($entry === null) {
            foreach ($this->entries as $lower => $name) {
                if (str_ends_with($lower, '/' . $file) && str_contains($lower, 'prompts/')) {
                    $entry = $name;
                    break;
                }
            }
        }
        if ($entry === null) {
            return null;
        }
        if (isset($this->extracted[$entry])) {
            return $this->extracted[$entry];
        }
        $stat = $this->zip->statName($entry);
        if ($stat === false || $stat['size'] === 0 || $stat['size'] > self::MAX_AUDIO_BYTES) {
            return null;
        }
        $target = substr(hash('sha256', $entry), 0, 24) . '.wav';
        if ($this->audioDir !== null) {
            $data = $this->zip->getFromName($entry, self::MAX_AUDIO_BYTES);
            if ($data === false || file_put_contents($this->audioDir . '/' . $target, $data) === false) {
                return null;
            }
            @chmod($this->audioDir . '/' . $target, 0600);
        }

        return $this->extracted[$entry] = $target;
    }

    /**
     * @return array<string, string>
     */
    private static function properties(SimpleXMLElement $node): array
    {
        $props = [];
        foreach ($node->Properties->DNProperty ?? [] as $p) {
            $props[self::text($p->Name)] = self::text($p->Value);
        }

        return $props;
    }

    private static function text(?SimpleXMLElement $node): string
    {
        return $node === null ? '' : trim((string) $node);
    }

    private static function bool(?SimpleXMLElement $node, bool $default = false): bool
    {
        $value = strtolower(self::text($node));

        return $value === '' ? $default : in_array($value, ['true', '1'], true);
    }
}
