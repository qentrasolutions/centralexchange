<?php

declare(strict_types=1);

namespace Cenx\Asterisk;

use Cenx\Telephony\BusinessHours;
use Cenx\Telephony\Destination;
use Cenx\Telephony\ExtensionNumber;
use Cenx\Telephony\FeatureCodes;

/**
 * Wählplan und Konfiguration für Gruppen, Klingelgruppen, Warteschlangen,
 * Sprachmenüs, Zeitpläne, Standortverbindungen, Sperrliste, Namensanzeige
 * und Aufzeichnung. Teil von ConfigGenerator, reine Funktion.
 *
 * Kontexte:
 *   cenx-local          interne Ziele (Nebenstellen, Gruppen, Schlangen, Menüs, Durchsagen)
 *   cenx-rg-<id>        Klingelgruppe
 *   cenx-queue-<id>     Warteschlange
 *   cenx-ivr-<id>       Sprachmenü
 *   cenx-sched-<id>     setzt CENX_OPEN nach Zeitplan und Tag/Nacht-Umschaltung
 *   cenx-screen         Sperrliste und Namensanzeige für eingehende Anrufe
 *   cenx-record         Aufzeichnung starten (einmal je Gespräch)
 *   cenx-promptrec      Ansage per Telefon aufnehmen (Funktionscode, Standard *77)
 *
 * Alle Kennziffern kommen aus FeatureCodes (Einstellungen > Funktionscodes).
 *   cenx-from-site-<id> Anrufe von einem anderen Standort
 */
final class FeatureGenerator
{
    public const DEFAULT_SOUNDS_DIR = '/var/lib/cenx/sounds';
    public const DEFAULT_RECORDINGS_DIR = '/var/spool/asterisk/monitor/cenx';
    /** Hier legt Asterisk per Telefon aufgenommene Ansagen ab, CENX übernimmt sie in die Datenbank. */
    public const DEFAULT_PROMPT_INBOX_DIR = '/var/spool/asterisk/cenx-prompts';
    /** @var array<string, array<int, true>> Typ => vorhandene IDs */
    private array $exists = [];

    private readonly FeatureCodes $codes;

    /**
     * @param array<int, array<string, mixed>> $extensionsById nur aktive Nebenstellen
     * @param array<string, string> $settings
     */
    public function __construct(
        private readonly PbxData $data,
        private readonly array $extensionsById,
        private readonly array $settings,
    ) {
        $this->codes = FeatureCodes::fromSettings($settings);
        foreach (
            [
            Destination::RING_GROUP => $data->ringGroups,
            Destination::QUEUE => $data->queues,
            Destination::IVR => $data->ivrs,
            Destination::CONFERENCE => $data->conferenceRooms,
            ] as $type => $rows
        ) {
            foreach ($rows as $row) {
                $this->exists[$type][(int) $row['id']] = true;
            }
        }
    }

    // ------------------------------------------------------------- Hilfen

    /**
     * @return list<string>
     */
    public function destination(Destination $destination): array
    {
        if ($destination->type === Destination::PROMPT) {
            $announce = $this->announce($destination->id);

            return $announce === [] ? ['NoOp(Ansage fehlt)', 'Hangup()'] : [...$announce, 'Wait(1)', 'Hangup()'];
        }

        return $destination->dialplan(
            $this->extensionsById,
            fn (string $type, int $id): bool => isset($this->exists[$type][$id]),
        );
    }

    private function dialString(int $extensionId): ?string
    {
        $ext = $this->extensionsById[$extensionId] ?? null;
        if ($ext === null || (int) ($ext['do_not_disturb'] ?? 0) === 1) {
            return null;
        }

        return ConfigGenerator::dialTarget($ext);
    }

    /**
     * @param list<int|string> $ids
     * @return list<string>
     */
    private function dialStrings(array $ids): array
    {
        return array_values(array_filter(array_map(fn ($id): ?string => $this->dialString((int) $id), $ids)));
    }

    public function soundPath(?int $promptId): ?string
    {
        if ($promptId === null || !isset($this->data->prompts[$promptId])) {
            return null;
        }
        if ($this->data->prompts[$promptId]['kind'] === 'moh') {
            return null; // Wartemusik liegt als Verzeichnis vor, nicht als einzelne Ansage
        }

        return $this->soundsDir() . '/prompt-' . $promptId;
    }

    /**
     * Abheben und Ansage abspielen; leer, wenn es die Ansage nicht (mehr) gibt.
     *
     * @return list<string>
     */
    public function announce(mixed $promptId): array
    {
        $path = $this->soundPath($promptId === null || $promptId === '' ? null : (int) $promptId);

        return $path === null ? [] : ['Answer()', "Playback({$path})"];
    }

    public function soundsDir(): string
    {
        return $this->path($this->settings['sounds_dir'] ?? self::DEFAULT_SOUNDS_DIR);
    }

    private function promptInboxDir(): string
    {
        return $this->path($this->settings['prompt_inbox_dir'] ?? self::DEFAULT_PROMPT_INBOX_DIR);
    }

    private function recordingsDir(): string
    {
        return $this->path($this->settings['recordings_dir'] ?? self::DEFAULT_RECORDINGS_DIR);
    }

    private function path(string $path): string
    {
        if (!preg_match('#^/[A-Za-z0-9_./-]+$#', $path)) {
            throw new \InvalidArgumentException("Ungültiger Pfad: {$path}");
        }

        return rtrim($path, '/');
    }

    /** Namen für CALLERID(name): nichts, was Ausdrücke oder Argumente bildet. */
    public static function safeName(string $name): string
    {
        $name = (string) preg_replace('/[\x00-\x1F\x7F$\{\}\[\]\(\),;"\\\\|<>`]/u', ' ', $name);

        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    /**
     * Schreibweisen einer Rufnummer, wie sie vom Provider kommen können.
     *
     * @return list<string>
     */
    public static function numberVariants(string $number): array
    {
        $number = (string) preg_replace('/[^0-9+]/', '', $number);
        if ($number === '' || $number === '+') {
            return [];
        }
        if (str_starts_with($number, '00')) {
            $number = '+' . substr($number, 2);
        } elseif (str_starts_with($number, '0')) {
            $number = '+43' . substr($number, 1);
        }
        if (!str_starts_with($number, '+')) {
            return [$number];
        }
        $plain = substr($number, 1);
        $variants = [$number, $plain, '00' . $plain];
        if (str_starts_with($plain, '43')) {
            $variants[] = '0' . substr($plain, 2);
        }

        return array_values(array_unique($variants));
    }

    public function recordsAnything(): bool
    {
        foreach ($this->extensionsById as $ext) {
            if ((int) ($ext['recording_enabled'] ?? 0) === 1) {
                return true;
            }
        }
        foreach ($this->data->queues as $queue) {
            if ((int) ($queue['record_calls'] ?? 0) === 1) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------- PJSIP

    /**
     * Gruppen für Heranholen (F-TEL-09).
     *
     * @return array<string, string>
     */
    public function pickupOptions(int $extensionId): array
    {
        $groups = [];
        foreach ($this->data->groups as $group) {
            $members = array_map('intval', $group['members'] ?? []);
            if ((int) $group['pickup_enabled'] === 1 && in_array($extensionId, $members, true)) {
                $groups[] = 'cenx-g' . (int) $group['id'];
            }
        }
        if ($groups === []) {
            return [];
        }

        return ['named_call_group' => implode(',', $groups), 'named_pickup_group' => implode(',', $groups)];
    }

    /**
     * @param callable(string, array<string, string>, list<string>=): string $section
     */
    public function pjsipSites(callable $section): string
    {
        $out = '';
        foreach ($this->data->siteLinks as $site) {
            $name = 'cenx-site-' . (int) $site['id'];
            $host = ConfigValue::host((string) $site['host']);
            $port = (int) $site['port'];
            $transport = in_array($site['transport'], ['udp', 'tcp', 'tls'], true)
                ? (string) $site['transport']
                : 'udp';
            $hasOut = (string) $site['remote_username'] !== '' && (string) $site['remote_secret'] !== '';
            $endpoint = [
                'type' => 'endpoint',
                'transport' => 'cenx-' . $transport,
                'context' => 'cenx-from-site-' . (int) $site['id'],
                'disallow' => 'all',
                'allow' => 'g722,alaw,ulaw',
                'aors' => $name,
                'auth' => $name . '-auth',
                'direct_media' => 'no',
                'rtp_symmetric' => 'yes',
                'force_rport' => 'yes',
                'rewrite_contact' => 'yes',
                'dtmf_mode' => 'rfc4733',
                'send_pai' => 'yes',
            ];
            if ($hasOut) {
                $endpoint['outbound_auth'] = $name . '-out';
            }
            $out .= '; Standort: ' . ConfigValue::text((string) $site['name']) . "\n";
            $out .= $section($name, $endpoint);
            $out .= $section($name . '-auth', [
                'type' => 'auth',
                'auth_type' => 'userpass',
                'username' => $name,
                'password' => ConfigValue::secret((string) $site['local_secret']),
            ]);
            if ($hasOut) {
                $out .= $section($name . '-out', [
                    'type' => 'auth',
                    'auth_type' => 'userpass',
                    'username' => ConfigValue::identifier((string) $site['remote_username']),
                    'password' => ConfigValue::secret((string) $site['remote_secret']),
                ]);
            }
            $out .= $section($name, [
                'type' => 'aor',
                'contact' => "sip:{$host}:{$port}" . ($transport === 'udp' ? '' : ";transport={$transport}"),
                'qualify_frequency' => '60',
            ]);
            $out .= $section($name . '-identify', ['type' => 'identify', 'endpoint' => $name, 'match' => $host]);
        }

        return $out;
    }

    // ---------------------------------------------------------- Wählplan

    /**
     * Zusätzliche Zeilen in cenx-internal: Kennziffern und andere Standorte.
     */
    public function internalLines(): string
    {
        $out = "include => cenx-local\n";
        $out .= "exten => {$this->code(FeatureCodes::PICKUP)},1,Pickup()\n same => n,Hangup()\n";
        $out .= $this->selfServiceLines();
        $code = $this->code(FeatureCodes::PROMPT_RECORD);
        $skip = strlen($code);
        $out .= "exten => {$code},1,Set(CENX_PROMPT_TARGET=0)\n same => n,Goto(cenx-promptrec,s,1)\n";
        $out .= "exten => _{$code}.,1,Set(CENX_PROMPT_TARGET=\${FILTER(0123456789,\${EXTEN:{$skip}})})\n";
        $out .= " same => n,Goto(cenx-promptrec,s,1)\n";
        $login = $this->code(FeatureCodes::QUEUE_LOGIN);
        $logout = $this->code(FeatureCodes::QUEUE_LOGOUT);
        foreach ($this->data->queues as $queue) {
            $number = ConfigValue::number((string) $queue['number']);
            $name = 'cenx-queue-' . (int) $queue['id'];
            // Agenten klingeln auf allen Geräten der Nebenstelle (Telefon und Webclient)
            $out .= "exten => {$login}{$number},1,AddQueueMember({$name},Local/\${CENX_EXTENSION}@cenx-agent/n,,,"
                . "\${CENX_EXTENSION},hint:\${CENX_EXTENSION}@cenx-local)\n";
            $out .= " same => n,Playback(agent-loginok)\n same => n,Hangup()\n";
            $out .= "exten => {$logout}{$number},1,RemoveQueueMember({$name},Local/\${CENX_EXTENSION}@cenx-agent/n)\n";
            $out .= " same => n,Playback(agent-loggedoff)\n same => n,Hangup()\n";
        }
        $dayNight = $this->code(FeatureCodes::DAY_NIGHT);
        foreach ($this->data->schedules as $schedule) {
            $id = (int) $schedule['id'];
            $key = "cenx/sched{$id}";
            $out .= "exten => {$dayNight}{$id},1,Answer()\n";
            $out .= " same => n,GotoIf(\$[\${DB_EXISTS({$key})}]?off)\n";
            $out .= " same => n,Set(DB({$key})=night)\n";
            $out .= " same => n,Playback(beep)\n same => n,Hangup()\n";
            $out .= " same => n(off),NoOp(\${DB_DELETE({$key})})\n";
            $out .= " same => n,Playback(beep&beep)\n same => n,Hangup()\n";
        }
        foreach ($this->data->siteLinks as $site) {
            $pattern = $this->sitePattern($site);
            $strip = (int) $site['strip_prefix'] === 1 ? strlen((string) $site['dial_prefix']) : 0;
            $endpoint = 'cenx-site-' . (int) $site['id'];
            $number = $strip > 0 ? "\${EXTEN:{$strip}}" : '${EXTEN}';
            $out .= "exten => {$pattern},1,NoOp(Standort " . ConfigValue::text((string) $site['name']) . ")\n";
            $out .= " same => n,Dial(PJSIP/{$number}@{$endpoint},,T)\n same => n,Congestion(3)\n";
        }

        return $out;
    }

    /**
     * Eingestellter Funktionscode, für Wählplan-Muster gesichert.
     */
    public function code(string $key): string
    {
        $code = $this->codes->get($key);
        if (preg_match('/^[*#][0-9*#]+$/', $code) !== 1) {
            throw new \InvalidArgumentException("Ungültiger Funktionscode: {$code}");
        }

        return $code;
    }

    /**
     * Heranholen von einer bestimmten Nebenstelle, Nicht stören und Rufumleitung
     * per Telefon. Nicht stören und Umleitung liegen in der Asterisk-Datenbank
     * (cenx/dnd/<Nebenstelle>, cenx/cf/<Nebenstelle>) und wirken zusätzlich zu den
     * Einstellungen der Nebenstelle im Webinterface.
     */
    private function selfServiceLines(): string
    {
        $out = '';
        $pickup = $this->code(FeatureCodes::DIRECTED_PICKUP);
        foreach ($this->extensionsById as $ext) {
            $number = ConfigValue::number((string) $ext['number']);
            $endpoint = ConfigGenerator::endpointName($ext);
            $out .= "exten => {$pickup}{$number},1,PickupChan(PJSIP/{$endpoint},p)\n same => n,Hangup()\n";
        }
        $own = '${FILTER(0123456789,${CENX_EXTENSION})}';
        $guard = " same => n,GotoIf(\$[\"{$own}\" = \"\"]?denied)\n";
        $denied = " same => n,Hangup()\n same => n(denied),Playback(access-denied)\n same => n,Hangup()\n";

        $on = $this->code(FeatureCodes::DND_ON);
        $out .= "exten => {$on},1,Answer()\n" . $guard;
        $out .= " same => n,Set(DB(cenx/dnd/{$own})=1)\n same => n,Playback(beep)\n" . $denied;
        $off = $this->code(FeatureCodes::DND_OFF);
        $out .= "exten => {$off},1,Answer()\n" . $guard;
        $out .= " same => n,NoOp(\${DB_DELETE(cenx/dnd/{$own})})\n";
        $out .= " same => n,Playback(beep&beep)\n" . $denied;

        $forward = $this->code(FeatureCodes::FORWARD_ON);
        $skip = strlen($forward);
        $out .= "exten => _{$forward}X.,1,Answer()\n" . $guard;
        $out .= " same => n,Set(DB(cenx/cf/{$own})=\${FILTER(0123456789,\${EXTEN:{$skip}})})\n";
        $out .= " same => n,Playback(call-fwd-unconditional)\n";
        $out .= " same => n,SayDigits(\${FILTER(0123456789,\${EXTEN:{$skip}})})\n";
        $out .= $denied;
        $cancel = $this->code(FeatureCodes::FORWARD_OFF);
        $out .= "exten => {$cancel},1,Answer()\n" . $guard;
        $out .= " same => n,NoOp(\${DB_DELETE(cenx/cf/{$own})})\n";
        $out .= " same => n,Playback(call-fwd-cancelled)\n" . $denied;

        return $out;
    }

    /**
     * @param array<string, mixed> $site
     */
    private function sitePattern(array $site): string
    {
        $prefix = (string) $site['dial_prefix'];
        $start = (string) $site['number_start'];
        if (!preg_match('/^[0-9]*$/', $prefix . $start)) {
            throw new \InvalidArgumentException('Ungültige Vorwahl');
        }
        $rest = max(0, (int) $site['number_length'] - strlen($start));

        return '_' . $prefix . $start . str_repeat('X', $rest);
    }

    /**
     * @param list<array<string, mixed>> $extensions
     */
    public function localContext(array $extensions): string
    {
        $out = "[cenx-local]\n";
        foreach ($extensions as $ext) {
            $number = ConfigValue::number((string) $ext['number']);
            $target = ConfigGenerator::dialTarget($ext);
            // hint: Zustand über alle Geräte für Team-Ansicht, Präsenz und Warteschlangen
            $out .= "exten => {$number},hint,{$target}\n";
            $out .= "exten => {$number},1,Gosub(cenx-ext-{$number},s,1)\n same => n,Hangup()\n";
        }
        $targets = [
            ['cenx-rg-', $this->data->ringGroups],
            ['cenx-queue-', $this->data->queues],
            ['cenx-ivr-', $this->data->ivrs],
        ];
        foreach ($targets as [$context, $rows]) {
            foreach ($rows as $row) {
                if (($row['number'] ?? null) === null || $row['number'] === '') {
                    continue;
                }
                $number = ConfigValue::number((string) $row['number']);
                $out .= "exten => {$number},1,Goto({$context}" . (int) $row['id'] . ",s,1)\n";
            }
        }
        foreach ($this->data->groups as $group) {
            if (($group['paging_number'] ?? null) === null || $group['paging_number'] === '') {
                continue;
            }
            $targets = $this->dialStrings($group['members'] ?? []);
            $number = ConfigValue::number((string) $group['paging_number']);
            $out .= "exten => {$number},1,NoOp(Durchsage " . ConfigValue::text((string) $group['name']) . ")\n";
            if ($targets === []) {
                $out .= " same => n,Congestion(3)\n";
                continue;
            }
            $out .= ' same => n,Page(' . implode('&', $targets) . ",db(cenx-autoanswer^s^1),30)\n same => n,Hangup()\n";
        }

        return $out . "\n";
    }

    public function contexts(): string
    {
        $out = $this->autoAnswer() . $this->recordContext() . $this->promptRecordContext() . $this->screenContext()
            . $this->agentContext();
        foreach ($this->data->ringGroups as $group) {
            $out .= $this->ringGroup($group);
        }
        foreach ($this->data->queues as $queue) {
            $out .= $this->queueContext($queue);
        }
        foreach ($this->data->ivrs as $ivr) {
            $out .= $this->ivr($ivr);
        }
        foreach ($this->data->schedules as $schedule) {
            $out .= $this->schedule($schedule);
        }
        foreach ($this->data->siteLinks as $site) {
            $out .= $this->fromSite($site);
        }

        return $out;
    }

    /**
     * Warteschlangen-Agenten (Local/<nr>@cenx-agent): klingeln auf allen Geräten
     * der Nebenstelle; bei „Nicht stören“ gilt der Agent als besetzt.
     */
    private function agentContext(): string
    {
        if ($this->extensionsById === []) {
            return '';
        }
        $out = "[cenx-agent]\n";
        foreach ($this->extensionsById as $ext) {
            $number = ConfigValue::number((string) $ext['number']);
            $out .= "exten => {$number},1,GotoIf(\$[\"\${DB(cenx-status/{$number})}\" = \"dnd\"]?busy)\n";
            $out .= (int) ($ext['do_not_disturb'] ?? 0) === 1
                ? " same => n,Goto(busy)\n"
                : ' same => n,Dial(' . ConfigGenerator::dialTarget($ext) . ",,t)\n same => n,Hangup()\n";
            $out .= " same => n(busy),Busy(5)\n";
        }

        return $out . "\n";
    }

    private function autoAnswer(): string
    {
        // Durchsage: Telefone nehmen automatisch mit Lautsprecher ab (Snom/Yealink/Grandstream).
        return "[cenx-autoanswer]\n"
            . "exten => s,1,Set(PJSIP_HEADER(add,Alert-Info)=<http://localhost>\\;info=alert-autoanswer\\;delay=0)\n"
            . " same => n,Set(PJSIP_HEADER(add,Call-Info)=<sip:localhost>\\;answer-after=0)\n"
            . " same => n,Return()\n\n";
    }

    private function recordContext(): string
    {
        $dir = $this->recordingsDir();
        $announcement = $this->soundPath(
            ctype_digit($this->settings['recording_announcement_id'] ?? '')
                ? (int) $this->settings['recording_announcement_id']
                : null,
        );
        $out = "[cenx-record]\n";
        $out .= "exten => s,1,GotoIf(\$[\"\${CENX_RECORDING}\" = \"1\"]?done)\n";
        $out .= " same => n,Set(__CENX_RECORDING=1)\n";
        if ($announcement !== null) {
            // Hinweis an Anrufer von außen (NF-DS-04)
            $out .= " same => n,ExecIf(\$[\"\${CENX_FROM_TRUNK}\" = \"1\"]?Answer())\n";
            $out .= " same => n,ExecIf(\$[\"\${CENX_FROM_TRUNK}\" = \"1\"]?Playback({$announcement}))\n";
        }
        $out .= " same => n,Set(CENX_RECFILE=\${STRFTIME(\${EPOCH},,%Y%m%d-%H%M%S)}-\${UNIQUEID}.wav)\n";
        $out .= " same => n,MixMonitor({$dir}/\${CENX_RECFILE},b)\n";
        $out .= " same => n,Set(CDR(userfield)=rec:\${CENX_RECFILE})\n";
        $out .= " same => n(done),Return()\n\n";

        return $out;
    }

    /**
     * Ansage per Telefon: Aufnahme nach dem Piepton, Ende mit #. Danach wird
     * sie vorgespielt; 2 nimmt neu auf, 1 oder Auflegen speichert. Erst beim
     * Auflegen bekommt die Datei ihren endgültigen Namen
     * <Ansage-Nr. oder 0>-<Nebenstelle>-<Zeit>.wav, vorher holt CENX sie nicht ab.
     * Nur Nebenstellen mit der Berechtigung "Ansagen aufnehmen" (CENX_PROMPTREC).
     */
    private function promptRecordContext(): string
    {
        $dir = $this->promptInboxDir();
        $out = "[cenx-promptrec]\n";
        $out .= "exten => s,1,GotoIf(\$[\"\${CENX_PROMPTREC}\" != \"1\" | \"\${CENX_EXTENSION}\" = \"\"]?denied)\n";
        $out .= " same => n,Set(CENX_PROMPT_TARGET=\$[0\${CENX_PROMPT_TARGET} + 0])\n";
        $out .= " same => n,Set(CENX_RECBASE={$dir}/\${CENX_PROMPT_TARGET}-\${FILTER(0123456789,\${CENX_EXTENSION})}"
            . "-\${EPOCH})\n";
        $out .= " same => n,Answer()\n same => n,Wait(1)\n";
        $out .= " same => n(record),Record(\${CENX_RECBASE}.part.wav,0,300,k)\n";
        $out .= " same => n,Playback(\${CENX_RECBASE}.part)\n";
        $out .= " same => n,Read(CENX_CHOICE,beep,1,,1,6)\n";
        $out .= " same => n,GotoIf(\$[\"\${CENX_CHOICE}\" = \"2\"]?record)\n";
        $out .= " same => n,Playback(auth-thankyou)\n same => n,Hangup()\n";
        $out .= " same => n(denied),Answer()\n same => n,Playback(access-denied)\n same => n,Hangup()\n";
        $out .= "exten => h,1,GotoIf(\$[\"\${CENX_RECBASE}\" = \"\"]?done)\n";
        $out .= " same => n,System(mv -f \${CENX_RECBASE}.part.wav \${CENX_RECBASE}.wav)\n";
        $out .= " same => n(done),NoOp()\n\n";

        return $out;
    }

    public function screens(): bool
    {
        return $this->data->blockedNumbers !== []
            || $this->data->contacts !== []
            || (new CallRestrictions($this->data->restrictions))->hasInbound();
    }

    private function screenContext(): string
    {
        $out = "[cenx-screen]\n";
        $out .= "exten => s,1,NoOp(Pruefung Anrufer \${CALLERID(num)})\n";
        if (in_array('anonymous', $this->data->blockedNumbers, true)) {
            $out .= " same => n,GotoIf(\$[\"\${CALLERID(num)}\" = \"\" | \"\${CALLERID(num)}\" = \"anonymous\""
                . " | \"\${CALLERID(pres):0:7}\" = \"prohib_\"]?block)\n";
        }
        $out .= " same => n,GotoIf(\$[\"\${CALLERID(num)}\" = \"\"]?done)\n";
        $out .= " same => n,GotoIf(\$[\${DIALPLAN_EXISTS(cenx-blocked,\${CALLERID(num)},1)}]?block)\n";
        $out .= (new CallRestrictions($this->data->restrictions))->screenLines();
        $out .= " same => n,ExecIf(\$[\${DIALPLAN_EXISTS(cenx-cidname,\${CALLERID(num)},1)}]"
            . "?Gosub(cenx-cidname,\${CALLERID(num)},1))\n";
        $out .= " same => n(done),Return()\n";
        $out .= " same => n(block),NoOp(Gesperrte Nummer)\n same => n,Hangup(21)\n\n";

        $out .= "[cenx-blocked]\n";
        $seen = [];
        foreach ($this->data->blockedNumbers as $number) {
            foreach (self::numberVariants($number) as $variant) {
                if (!isset($seen[$variant])) {
                    $seen[$variant] = true;
                    $out .= "exten => {$variant},1,Hangup(21)\n";
                }
            }
        }
        $out .= "\n[cenx-cidname]\n";
        $seen = [];
        foreach ($this->data->contacts as $contact) {
            $name = self::safeName(
                trim($contact['first_name'] . ' ' . $contact['last_name']) ?: (string) $contact['company'],
            );
            if ($name === '') {
                continue;
            }
            foreach (['phone_business', 'phone_mobile', 'phone_other'] as $column) {
                foreach (self::numberVariants((string) ($contact[$column] ?? '')) as $variant) {
                    if (isset($seen[$variant]) || strlen($variant) < 4) {
                        continue;
                    }
                    $seen[$variant] = true;
                    $out .= "exten => {$variant},1,Set(CALLERID(name)={$name})\n same => n,Return()\n";
                }
            }
        }

        return $out . "\n";
    }

    /**
     * Zeilen für eine eingehende Rufnummer (ohne die erste NoOp-Zeile).
     *
     * @param array<string, mixed> $did
     * @param array<int, array<string, mixed>> $trunksById
     * @return list<string>
     */
    public function inboundLines(array $did, array $trunksById): array
    {
        return [...$this->inboundPreamble($did, $trunksById), ...$this->inboundRouting($did)];
    }

    /**
     * Was für jeden Anruf über die Rufnummer gilt, auch für Durchwahlen eines
     * Blocks: Sperrliste, Aufzeichnung, Namenszusatz.
     *
     * @param array<string, mixed> $did
     * @param array<int, array<string, mixed>> $trunksById
     * @return list<string>
     */
    public function inboundPreamble(array $did, array $trunksById): array
    {
        $lines = [];
        if ($this->screens()) {
            $lines[] = 'Gosub(cenx-screen,s,1)';
        }
        if (($this->settings['recording_announcement_id'] ?? '') !== '') {
            $lines[] = 'Set(__CENX_FROM_TRUNK=1)';
        }
        $prefix = self::safeName((string) ($did['cid_name_prefix'] ?? ''));
        if ($prefix !== '') {
            $lines[] = "Set(CALLERID(name)={$prefix} \${CALLERID(name)})";
        }
        $trunk = $trunksById[(int) ($did['trunk_id'] ?? 0)] ?? null;
        if ($trunk !== null && (int) ($trunk['record_calls'] ?? 0) === 1) {
            $lines[] = 'Gosub(cenx-record,s,1)';
        }

        return $lines;
    }

    /**
     * Ziel der Rufnummer, mit Zeitplan und Ziel außerhalb der Bürozeiten.
     *
     * @param array<string, mixed> $did
     * @return list<string>
     */
    public function inboundRouting(array $did): array
    {
        $lines = [];
        $open = [
            ...$this->announce($did['greeting_prompt_id'] ?? null),
            ...$this->destination(Destination::fromRow($did, 'destination')),
        ];
        $scheduleId = $did['schedule_id'] ?? null;
        $hasSchedule = false;
        foreach ($this->data->schedules as $schedule) {
            $hasSchedule = $hasSchedule || (int) $schedule['id'] === (int) $scheduleId;
        }
        if ($scheduleId === null || !$hasSchedule) {
            return [...$lines, ...$open];
        }
        $lines[] = 'Gosub(cenx-sched-' . (int) $scheduleId . ',s,1)';
        $lines[] = 'GotoIf($["${CENX_OPEN}" = "0"]?closed)';
        array_push($lines, ...$open);
        $closed = [
            ...$this->announce($did['closed_prompt_id'] ?? null),
            ...$this->destination(Destination::fromRow($did, 'closed')),
        ];
        $closed[0] = '(closed)' . $closed[0];

        return [...$lines, ...$closed];
    }

    /**
     * @param array<string, mixed> $group
     */
    private function ringGroup(array $group): string
    {
        $id = (int) $group['id'];
        $seconds = max(5, min(300, (int) $group['ring_seconds']));
        $targets = $this->dialStrings($group['members'] ?? []);
        $out = "[cenx-rg-{$id}] ; " . ConfigValue::text((string) $group['name']) . "\n";
        $out .= "exten => s,1,NoOp(Klingelgruppe {$id})\n";
        $prefix = self::safeName((string) ($group['cid_name_prefix'] ?? ''));
        if ($prefix !== '') {
            $out .= " same => n,Set(CALLERID(name)={$prefix} \${CALLERID(name)})\n";
        }
        $announce = $this->announce($group['announce_prompt_id'] ?? null);
        $out .= self::same($announce);
        // Nach der Ansage ist der Anruf angenommen: Freizeichen selbst erzeugen
        $options = $announce === [] ? 't' : 'tr';
        if ($targets !== []) {
            switch ($group['strategy']) {
                case 'hunt':
                    foreach ($targets as $target) {
                        $out .= " same => n,Dial({$target},{$seconds},{$options})\n";
                    }
                    break;
                case 'rotate':
                    $count = count($targets);
                    $var = "CENX_RG{$id}";
                    $out .= " same => n,Set(CENX_START=\$[0\${{$var}} % {$count}])\n";
                    $out .= " same => n,Set(GLOBAL({$var})=\$[\${CENX_START} + 1])\n";
                    $out .= " same => n,Goto(o\${CENX_START})\n";
                    for ($start = 0; $start < $count; $start++) {
                        for ($i = 0; $i < $count; $i++) {
                            $label = $i === 0 ? "(o{$start})" : '';
                            $target = $targets[($start + $i) % $count];
                            $out .= " same => n{$label},Dial({$target},{$seconds},{$options})\n";
                        }
                        $out .= " same => n,Goto(fallback)\n";
                    }
                    break;
                default:
                    $out .= ' same => n,Dial(' . implode('&', $targets) . ",{$seconds},{$options})\n";
            }
        }
        $lines = $this->destination(Destination::fromRow($group, 'fallback'));
        $lines[0] = '(fallback)' . $lines[0];

        return $out . self::same($lines) . "\n";
    }

    /**
     * Zeilen als "same => n,App()"; eine Zeile "(label)App()" wird zu "same => n(label),App()".
     *
     * @param list<string> $lines
     */
    public static function same(array $lines): string
    {
        $out = '';
        foreach ($lines as $line) {
            $out .= preg_match('/^\(([a-z0-9]+)\)(.*)$/', $line, $m)
                ? " same => n({$m[1]}),{$m[2]}\n"
                : " same => n,{$line}\n";
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $queue
     */
    private function queueContext(array $queue): string
    {
        $id = (int) $queue['id'];
        $wait = max(10, (int) $queue['max_wait_seconds']);
        $out = "[cenx-queue-{$id}] ; " . ConfigValue::text((string) $queue['name']) . "\n";
        $out .= "exten => s,1,NoOp(Warteschlange {$id})\n same => n,Answer()\n";
        if ((int) ($queue['record_calls'] ?? 0) === 1) {
            $out .= " same => n,Set(__CENX_FROM_TRUNK=1)\n same => n,Gosub(cenx-record,s,1)\n";
        }
        $join = $this->soundPath(
            ($queue['join_prompt_id'] ?? null) === null ? null : (int) $queue['join_prompt_id'],
        );
        if ($join !== null) {
            $out .= " same => n,Playback({$join})\n";
        }
        $out .= " same => n,Queue(cenx-queue-{$id},t,,,{$wait})\n";
        foreach ($this->destination(Destination::fromRow($queue, 'fallback')) as $line) {
            $out .= " same => n,{$line}\n";
        }

        return $out . "\n";
    }

    /**
     * @param array<string, mixed> $ivr
     */
    private function ivr(array $ivr): string
    {
        $id = (int) $ivr['id'];
        $timeout = max(1, min(30, (int) $ivr['timeout_seconds']));
        $repeat = max(0, min(5, (int) $ivr['repeat_count']));
        $prompt = $this->soundPath($ivr['prompt_id'] === null ? null : (int) $ivr['prompt_id']);
        $out = "[cenx-ivr-{$id}] ; " . ConfigValue::text((string) $ivr['name']) . "\n";
        if ((int) $ivr['direct_dial'] === 1) {
            $out .= "include => cenx-local\n";
        }
        $out .= "exten => s,1,Answer()\n same => n,Set(CENX_TRIES=0)\n";
        $out .= " same => n(start),Set(TIMEOUT(digit)=3)\n";
        $out .= $prompt !== null ? " same => n,Background({$prompt})\n" : " same => n,NoOp(Keine Ansage)\n";
        $out .= " same => n,WaitExten({$timeout})\n";
        foreach ($ivr['options'] ?? [] as $option) {
            $digit = (string) $option['digit'];
            if (!preg_match('/^[0-9*#]$/', $digit)) {
                continue;
            }
            $lines = $this->destination(Destination::fromRow($option, 'target'));
            $out .= "exten => {$digit},1," . array_shift($lines) . "\n";
            foreach ($lines as $line) {
                $out .= " same => n,{$line}\n";
            }
        }
        $fallback = $this->destination(Destination::fromRow($ivr, 'timeout'));
        foreach (['t' => null, 'i' => 'Playback(option-is-invalid)'] as $exten => $first) {
            $out .= "exten => {$exten},1," . ($first ?? 'NoOp(Keine Eingabe)') . "\n";
            $out .= " same => n,Set(CENX_TRIES=\$[\${CENX_TRIES} + 1])\n";
            $out .= " same => n,GotoIf(\$[\${CENX_TRIES} <= {$repeat}]?s,start)\n";
            foreach ($fallback as $line) {
                $out .= " same => n,{$line}\n";
            }
        }

        return $out . "\n";
    }

    /**
     * @param array<string, mixed> $schedule
     */
    private function schedule(array $schedule): string
    {
        $id = (int) $schedule['id'];
        $key = "cenx/sched{$id}";
        $out = "[cenx-sched-{$id}] ; " . ConfigValue::text((string) $schedule['name']) . "\n";
        $out .= "exten => s,1,Set(CENX_MODE=)\n";
        $out .= " same => n,ExecIf(\$[\${DB_EXISTS({$key})}]?Set(CENX_MODE=\${DB_RESULT}))\n";
        $out .= " same => n,GotoIf(\$[\"\${CENX_MODE}\" = \"day\"]?open)\n";
        $out .= " same => n,GotoIf(\$[\"\${CENX_MODE}\" = \"night\"]?closed)\n";
        $days = BusinessHours::closedDays(
            (int) $schedule['austrian_holidays'] === 1,
            (string) $schedule['closed_dates'],
            $this->data->year,
        );
        if ($days !== []) {
            $out .= " same => n,Set(CENX_TODAY=\${STRFTIME(\${EPOCH},,%Y-%m-%d)})\n";
            foreach (array_chunk($days, 20) as $chunk) {
                $out .= " same => n,GotoIf(\$[\${REGEX(\"^(" . implode(
                    '|',
                    $chunk,
                ) . ")\$\" \${CENX_TODAY})}]?closed)\n";
            }
        }
        foreach (BusinessHours::decode((string) $schedule['hours']) as $day => $ranges) {
            foreach ($ranges as [$from, $to]) {
                $out .= " same => n,GotoIfTime({$from}-{$to}," . BusinessHours::DAYS[$day] . ",*,*?open)\n";
            }
        }
        $out .= " same => n(closed),Set(CENX_OPEN=0)\n same => n,Return()\n";
        $out .= " same => n(open),Set(CENX_OPEN=1)\n same => n,Return()\n\n";

        return $out;
    }

    /**
     * Anrufe vom anderen Standort erreichen interne Ziele und den Notruf; nach
     * außen nur, wenn ausdrücklich erlaubt, und dann höchstens Inland/Mobil.
     *
     * @param array<string, mixed> $site
     */
    private function fromSite(array $site): string
    {
        $id = (int) $site['id'];
        $prefix = $this->settings['outbound_prefix'] ?? '';
        $prefix = preg_match('/^[0-9]$/', $prefix) ? $prefix : '0';
        $out = "[cenx-from-site-{$id}]\ninclude => cenx-local\n";
        foreach (ExtensionNumber::EMERGENCY_NUMBERS as $emergency) {
            $out .= "exten => {$emergency},1,Goto(cenx-emergency,{$emergency},1)\n";
        }
        if ((int) $site['allow_outbound'] === 1) {
            $out .= "exten => _{$prefix}X.,1,Set(CENX_PERM=2)\n";
            $out .= " same => n,Set(CENX_OUTBOUND_CID=)\n";
            $out .= " same => n,Goto(cenx-outbound,\${EXTEN:1},1)\n";
        }
        $out .= "exten => i,1,Congestion(3)\n\n";

        return $out;
    }

    // ------------------------------------------------- queues.conf, musiconhold.conf

    public function queuesConf(string $header): string
    {
        $out = $header . "\n";
        foreach ($this->data->queues as $queue) {
            $id = (int) $queue['id'];
            $strategy = in_array(
                $queue['strategy'],
                ['ringall', 'leastrecent', 'fewestcalls', 'random', 'rrmemory', 'linear'],
                true,
            )
                ? $queue['strategy'] : 'rrmemory';
            $moh = $this->mohClass($queue['moh_prompt_id'] ?? null) ?? $this->defaultMohClass() ?? 'default';
            $out .= "[cenx-queue-{$id}] ; " . ConfigValue::text((string) $queue['name']) . "\n";
            $out .= "strategy={$strategy}\n";
            $out .= 'timeout=' . max(5, (int) $queue['agent_ring_seconds']) . "\n";
            $out .= "retry=5\n";
            $out .= 'wrapuptime=' . max(0, (int) $queue['wrapup_seconds']) . "\n";
            $out .= "maxlen=0\njoinempty=yes\nleavewhenempty=no\nringinuse=no\nautofill=yes\n";
            $out .= "musicclass={$moh}\n";
            $out .= 'announce-position=' . ((int) $queue['announce_position'] === 1 ? 'yes' : 'no') . "\n";
            $frequency = (int) $queue['announce_position'] === 1 ? max(15, (int) $queue['announce_frequency']) : 0;
            $out .= 'announce-frequency=' . $frequency . "\n";
            $out .= "announce-holdtime=no\n";
            $periodic = $this->soundPath(
                ($queue['periodic_prompt_id'] ?? null) === null ? null : (int) $queue['periodic_prompt_id'],
            );
            if ($periodic !== null) {
                $out .= "periodic-announce={$periodic}\n";
                $out .= 'periodic-announce-frequency=' . max(15, (int) ($queue['periodic_seconds'] ?? 60)) . "\n";
            }
            foreach (array_values($queue['members'] ?? []) as $penalty => $extensionId) {
                $ext = $this->extensionsById[(int) $extensionId] ?? null;
                if ($ext === null) {
                    continue;
                }
                $member = ConfigValue::number((string) $ext['number']);
                $out .= "member => Local/{$member}@cenx-agent/n,{$penalty},{$member},hint:{$member}@cenx-local\n";
            }
            $out .= "\n";
        }

        return $out;
    }

    /**
     * Klasse einer hochgeladenen Wartemusik; null, wenn es sie nicht (mehr) gibt
     * oder die Datei eine Ansage ist.
     */
    public function mohClass(mixed $promptId): ?string
    {
        if ($promptId === null || $promptId === '' || !ctype_digit((string) $promptId)) {
            return null;
        }
        $prompt = $this->data->prompts[(int) $promptId] ?? null;

        return $prompt !== null && $prompt['kind'] === 'moh' ? 'cenx-moh-' . (int) $promptId : null;
    }

    /**
     * Systemweite Standard-Wartemusik (Einstellung default_moh_id): gilt für die
     * Halten-Taste am Telefon und überall, wo „Standard“ ausgewählt ist. Null
     * heißt: die mitgelieferte Musik von Asterisk (Klasse „default“).
     */
    public function defaultMohClass(): ?string
    {
        return $this->mohClass($this->settings['default_moh_id'] ?? null);
    }

    public function mohConf(string $header): string
    {
        $out = $header . "\n";
        foreach ($this->data->prompts as $id => $prompt) {
            if ($prompt['kind'] !== 'moh') {
                continue;
            }
            $out .= "[cenx-moh-{$id}]\nmode=files\ndirectory=" . $this->soundsDir() . "/moh-{$id}\n\n";
        }

        return $out;
    }
}
