<?php

declare(strict_types=1);

namespace Tx9\Asterisk;

use Tx9\Telephony\BusinessHours;
use Tx9\Telephony\Destination;
use Tx9\Telephony\FeatureCodes;

/**
 * Wählplan und Konfiguration für Gruppen, Klingelgruppen, Warteschlangen,
 * Sprachmenüs, Geschäftszeiten, Standortverbindungen, Sperrliste, Namensanzeige
 * und Aufzeichnung. Teil von ConfigGenerator, reine Funktion.
 *
 * Kontexte:
 *   tx9-local          interne Ziele (Nebenstellen, Klingelgruppen, Schlangen, Menüs)
 *   tx9-rg-<id>        Klingelgruppe
 *   tx9-queue-<id>     Warteschlange
 *   tx9-ivr-<id>       Sprachmenü
 *   tx9-sched-<id>     setzt TX9_OPEN nach Geschäftszeiten und Tag/Nacht-Umschaltung
 *   tx9-screen         Sperrliste und Namensanzeige für eingehende Anrufe
 *   tx9-record         Aufzeichnung starten (einmal je Gespräch)
 *   tx9-promptrec      Ansage per Telefon aufnehmen (Funktionscode, Standard *77)
 *
 * Alle Kennziffern kommen aus FeatureCodes (Einstellungen > Funktionscodes).
 *   tx9-from-site-<id> Anrufe von einem anderen Standort
 */
final class FeatureGenerator
{
    public const DEFAULT_SOUNDS_DIR = '/var/lib/tx9/sounds';
    public const DEFAULT_RECORDINGS_DIR = '/var/spool/asterisk/monitor/tx9';
    /** Hier legt Asterisk per Telefon aufgenommene Ansagen ab, TX9 übernimmt sie in die Datenbank. */
    public const DEFAULT_PROMPT_INBOX_DIR = '/var/spool/asterisk/tx9-prompts';
    /** @var array<string, array<int, true>> Typ => vorhandene IDs */
    private array $exists = [];

    private readonly FeatureCodes $codes;

    private ?QueueCallbackGenerator $callbacks = null;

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
            Destination::FAX => $data->faxBoxes,
            ] as $type => $rows
        ) {
            foreach ($rows as $row) {
                $this->exists[$type][(int) $row['id']] = true;
            }
        }
    }

    // ------------------------------------------------------------- Hilfen

    /** Rückruf statt Warten (Warteschlangen) */
    public function callbacks(): QueueCallbackGenerator
    {
        return $this->callbacks ??= new QueueCallbackGenerator($this, $this->settings);
    }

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
                $groups[] = 'tx9-g' . (int) $group['id'];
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
            $name = 'tx9-site-' . (int) $site['id'];
            $host = ConfigValue::host((string) $site['host']);
            $port = (int) $site['port'];
            $transport = in_array($site['transport'], ['udp', 'tcp', 'tls'], true)
                ? (string) $site['transport']
                : 'udp';
            $hasOut = (string) $site['remote_username'] !== '' && (string) $site['remote_secret'] !== '';
            $endpoint = [
                'type' => 'endpoint',
                'transport' => 'tx9-' . $transport,
                'context' => 'tx9-from-site-' . (int) $site['id'],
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
     * Zusätzliche Zeilen in tx9-internal: Kennziffern und andere Standorte.
     */
    public function internalLines(): string
    {
        $out = "include => tx9-local\n";
        $out .= "exten => {$this->code(FeatureCodes::PICKUP)},1,Pickup()\n same => n,Hangup()\n";
        $out .= $this->selfServiceLines();
        $code = $this->code(FeatureCodes::PROMPT_RECORD);
        $skip = strlen($code);
        $out .= "exten => {$code},1,Set(TX9_PROMPT_TARGET=0)\n same => n,Goto(tx9-promptrec,s,1)\n";
        $out .= "exten => _{$code}.,1,Set(TX9_PROMPT_TARGET=\${FILTER(0123456789,\${EXTEN:{$skip}})})\n";
        $out .= " same => n,Goto(tx9-promptrec,s,1)\n";
        $login = $this->code(FeatureCodes::QUEUE_LOGIN);
        $logout = $this->code(FeatureCodes::QUEUE_LOGOUT);
        foreach ($this->data->queues as $queue) {
            $number = ConfigValue::number((string) $queue['number']);
            $name = 'tx9-queue-' . (int) $queue['id'];
            // Agenten klingeln auf allen Geräten der Nebenstelle (Telefon und Webclient)
            $out .= "exten => {$login}{$number},1,AddQueueMember({$name},Local/\${TX9_EXTENSION}@tx9-agent/n,,,"
                . "\${TX9_EXTENSION},hint:\${TX9_EXTENSION}@tx9-local)\n";
            $out .= " same => n,Playback(agent-loginok)\n same => n,Hangup()\n";
            $out .= "exten => {$logout}{$number},1,RemoveQueueMember({$name},Local/\${TX9_EXTENSION}@tx9-agent/n)\n";
            $out .= " same => n,Playback(agent-loggedoff)\n same => n,Hangup()\n";
        }
        $dayNight = $this->code(FeatureCodes::DAY_NIGHT);
        foreach ($this->data->schedules as $schedule) {
            $id = (int) $schedule['id'];
            $key = "tx9/sched{$id}";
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
            $endpoint = 'tx9-site-' . (int) $site['id'];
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
     * (tx9/dnd/<Nebenstelle>, tx9/cf/<Nebenstelle>) und wirken zusätzlich zu den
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
        $own = '${FILTER(0123456789,${TX9_EXTENSION})}';
        $guard = " same => n,GotoIf(\$[\"{$own}\" = \"\"]?denied)\n";
        $denied = " same => n,Hangup()\n same => n(denied),Playback(access-denied)\n same => n,Hangup()\n";

        $on = $this->code(FeatureCodes::DND_ON);
        $out .= "exten => {$on},1,Answer()\n" . $guard;
        $out .= " same => n,Set(DB(tx9/dnd/{$own})=1)\n same => n,Playback(beep)\n" . $denied;
        $off = $this->code(FeatureCodes::DND_OFF);
        $out .= "exten => {$off},1,Answer()\n" . $guard;
        $out .= " same => n,NoOp(\${DB_DELETE(tx9/dnd/{$own})})\n";
        $out .= " same => n,Playback(beep&beep)\n" . $denied;

        $forward = $this->code(FeatureCodes::FORWARD_ON);
        $skip = strlen($forward);
        $out .= "exten => _{$forward}X.,1,Answer()\n" . $guard;
        $out .= " same => n,Set(DB(tx9/cf/{$own})=\${FILTER(0123456789,\${EXTEN:{$skip}})})\n";
        $out .= " same => n,Playback(call-fwd-unconditional)\n";
        $out .= " same => n,SayDigits(\${FILTER(0123456789,\${EXTEN:{$skip}})})\n";
        $out .= $denied;
        $cancel = $this->code(FeatureCodes::FORWARD_OFF);
        $out .= "exten => {$cancel},1,Answer()\n" . $guard;
        $out .= " same => n,NoOp(\${DB_DELETE(tx9/cf/{$own})})\n";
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
        $out = "[tx9-local]\n";
        foreach ($extensions as $ext) {
            $number = ConfigValue::number((string) $ext['number']);
            $target = ConfigGenerator::dialTarget($ext);
            // hint: Zustand über alle Geräte für Team-Ansicht, Präsenz und Warteschlangen
            $out .= "exten => {$number},hint,{$target}\n";
            $out .= "exten => {$number},1,Gosub(tx9-ext-{$number},s,1)\n same => n,Hangup()\n";
        }
        $targets = [
            ['tx9-rg-', $this->data->ringGroups],
            ['tx9-queue-', $this->data->queues],
            ['tx9-ivr-', $this->data->ivrs],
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
        return $out . "\n";
    }

    public function contexts(): string
    {
        $out = $this->recordContext() . $this->promptRecordContext() . $this->screenContext()
            . $this->agentContext();
        foreach ($this->data->ringGroups as $group) {
            $out .= $this->ringGroup($group);
        }
        foreach ($this->data->queues as $queue) {
            $out .= $this->queueContext($queue);
        }
        $out .= $this->callbacks()->contexts($this->data->queues);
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
     * Warteschlangen-Agenten (Local/<nr>@tx9-agent): klingeln auf allen Geräten
     * der Nebenstelle; bei „Nicht stören“ gilt der Agent als besetzt.
     */
    private function agentContext(): string
    {
        if ($this->extensionsById === []) {
            return '';
        }
        $out = "[tx9-agent]\n";
        foreach ($this->extensionsById as $ext) {
            $number = ConfigValue::number((string) $ext['number']);
            $out .= "exten => {$number},1,GotoIf(\$[\"\${DB(tx9-status/{$number})}\" = \"dnd\"]?busy)\n";
            $out .= (int) ($ext['do_not_disturb'] ?? 0) === 1
                ? " same => n,Goto(busy)\n"
                : ' same => n,Dial(' . ConfigGenerator::dialTarget($ext) . ",,t)\n same => n,Hangup()\n";
            $out .= " same => n(busy),Busy(5)\n";
        }

        return $out . "\n";
    }

    private function recordContext(): string
    {
        $dir = $this->recordingsDir();
        $announcement = $this->soundPath(
            ctype_digit($this->settings['recording_announcement_id'] ?? '')
                ? (int) $this->settings['recording_announcement_id']
                : null,
        );
        $out = "[tx9-record]\n";
        $out .= "exten => s,1,GotoIf(\$[\"\${TX9_RECORDING}\" = \"1\"]?done)\n";
        $out .= " same => n,Set(__TX9_RECORDING=1)\n";
        if ($announcement !== null) {
            // Hinweis an Anrufer von außen (NF-DS-04)
            $out .= " same => n,ExecIf(\$[\"\${TX9_FROM_TRUNK}\" = \"1\"]?Answer())\n";
            $out .= " same => n,ExecIf(\$[\"\${TX9_FROM_TRUNK}\" = \"1\"]?Playback({$announcement}))\n";
        }
        $out .= " same => n,Set(TX9_RECFILE=\${STRFTIME(\${EPOCH},,%Y%m%d-%H%M%S)}-\${UNIQUEID}.wav)\n";
        $out .= " same => n,MixMonitor({$dir}/\${TX9_RECFILE},b)\n";
        $out .= " same => n,Set(CDR(userfield)=rec:\${TX9_RECFILE})\n";
        $out .= " same => n(done),Return()\n\n";

        return $out;
    }

    /**
     * Ansage per Telefon: Aufnahme nach dem Piepton, Ende mit #. Danach wird
     * sie vorgespielt; 2 nimmt neu auf, 1 oder Auflegen speichert. Erst beim
     * Auflegen bekommt die Datei ihren endgültigen Namen
     * <Ansage-Nr. oder 0>-<Nebenstelle>-<Zeit>.wav, vorher holt TX9 sie nicht ab.
     * Nur Nebenstellen mit der Berechtigung "Ansagen aufnehmen" (TX9_PROMPTREC).
     */
    private function promptRecordContext(): string
    {
        $dir = $this->promptInboxDir();
        $out = "[tx9-promptrec]\n";
        $out .= "exten => s,1,GotoIf(\$[\"\${TX9_PROMPTREC}\" != \"1\" | \"\${TX9_EXTENSION}\" = \"\"]?denied)\n";
        $out .= " same => n,Set(TX9_PROMPT_TARGET=\$[0\${TX9_PROMPT_TARGET} + 0])\n";
        $out .= " same => n,Set(TX9_RECBASE={$dir}/\${TX9_PROMPT_TARGET}-\${FILTER(0123456789,\${TX9_EXTENSION})}"
            . "-\${EPOCH})\n";
        $out .= " same => n,Answer()\n same => n,Wait(1)\n";
        $out .= " same => n(record),Record(\${TX9_RECBASE}.part.wav,0,300,k)\n";
        $out .= " same => n,Playback(\${TX9_RECBASE}.part)\n";
        $out .= " same => n,Read(TX9_CHOICE,beep,1,,1,6)\n";
        $out .= " same => n,GotoIf(\$[\"\${TX9_CHOICE}\" = \"2\"]?record)\n";
        $out .= " same => n,Playback(auth-thankyou)\n same => n,Hangup()\n";
        $out .= " same => n(denied),Answer()\n same => n,Playback(access-denied)\n same => n,Hangup()\n";
        $out .= "exten => h,1,GotoIf(\$[\"\${TX9_RECBASE}\" = \"\"]?done)\n";
        $out .= " same => n,System(mv -f \${TX9_RECBASE}.part.wav \${TX9_RECBASE}.wav)\n";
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
        $out = "[tx9-screen]\n";
        $out .= "exten => s,1,NoOp(Pruefung Anrufer \${CALLERID(num)})\n";
        if (in_array('anonymous', $this->data->blockedNumbers, true)) {
            $out .= " same => n,GotoIf(\$[\"\${CALLERID(num)}\" = \"\" | \"\${CALLERID(num)}\" = \"anonymous\""
                . " | \"\${CALLERID(pres):0:7}\" = \"prohib_\"]?block)\n";
        }
        $out .= " same => n,GotoIf(\$[\"\${CALLERID(num)}\" = \"\"]?done)\n";
        $out .= " same => n,GotoIf(\$[\${DIALPLAN_EXISTS(tx9-blocked,\${CALLERID(num)},1)}]?block)\n";
        $out .= (new CallRestrictions($this->data->restrictions))->screenLines();
        $out .= " same => n,ExecIf(\$[\${DIALPLAN_EXISTS(tx9-cidname,\${CALLERID(num)},1)}]"
            . "?Gosub(tx9-cidname,\${CALLERID(num)},1))\n";
        $out .= " same => n(done),Return()\n";
        $out .= " same => n(block),NoOp(Gesperrte Nummer)\n same => n,Hangup(21)\n\n";

        $out .= "[tx9-blocked]\n";
        $seen = [];
        foreach ($this->data->blockedNumbers as $number) {
            foreach (self::numberVariants($number) as $variant) {
                if (!isset($seen[$variant])) {
                    $seen[$variant] = true;
                    $out .= "exten => {$variant},1,Hangup(21)\n";
                }
            }
        }
        $out .= "\n[tx9-cidname]\n";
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
            $lines[] = 'Gosub(tx9-screen,s,1)';
        }
        if (($this->settings['recording_announcement_id'] ?? '') !== '') {
            $lines[] = 'Set(__TX9_FROM_TRUNK=1)';
        }
        $prefix = self::safeName((string) ($did['cid_name_prefix'] ?? ''));
        if ($prefix !== '') {
            $lines[] = "Set(CALLERID(name)={$prefix} \${CALLERID(name)})";
        }
        $trunk = $trunksById[(int) ($did['trunk_id'] ?? 0)] ?? null;
        if ($trunk !== null && (int) ($trunk['record_calls'] ?? 0) === 1) {
            $lines[] = 'Gosub(tx9-record,s,1)';
        }

        return $lines;
    }

    /**
     * Ziel der Rufnummer, mit Geschäftszeiten und Ziel außerhalb der Geschäftszeiten.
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
        $lines[] = 'Gosub(tx9-sched-' . (int) $scheduleId . ',s,1)';
        $closedTarget = $this->destination(Destination::fromRow($did, 'closed'));
        $holiday = $this->announce($did['holiday_prompt_id'] ?? null);
        $ownPrompts = $this->scheduleHasHolidayPrompts((int) $scheduleId);
        if ($holiday !== [] || $ownPrompts) {
            $lines[] = 'GotoIf($["${TX9_HOLIDAY}" = "1"]?holiday)';
        }
        $lines[] = 'GotoIf($["${TX9_OPEN}" = "0"]?closed)';
        array_push($lines, ...$open);
        if ($ownPrompts) {
            // Eigene Ansage des Feiertags hat Vorrang, dann dasselbe Ziel wie außerhalb der Geschäftszeiten
            $lines[] = '(holiday)GotoIf($["${TX9_HOLIDAY_PROMPT}" = ""]?'
                . ($holiday !== [] ? 'holidaydefault' : 'closed') . ')';
            array_push($lines, 'Answer()', 'Playback(${TX9_HOLIDAY_PROMPT})', ...$closedTarget);
        }
        if ($holiday !== []) {
            // Feiertagsansage statt der Ansage außerhalb der Geschäftszeiten, dann dasselbe Ziel
            $holiday = [...$holiday, ...$closedTarget];
            $holiday[0] = '(' . ($ownPrompts ? 'holidaydefault' : 'holiday') . ')' . $holiday[0];
            array_push($lines, ...$holiday);
        }
        $closed = [...$this->announce($did['closed_prompt_id'] ?? null), ...$closedTarget];
        $closed[0] = '(closed)' . $closed[0];

        return [...$lines, ...$closed];
    }

    /**
     * Rufziel eines Trunks (Weiterleiten an) als Zeilen einer eingehenden Regel:
     * Ziel, Geschäftszeiten, Ziel außerhalb der Geschäftszeiten und Feiertagsansage.
     *
     * @param array<string, mixed> $trunk
     * @return array<string, mixed>
     */
    public static function trunkRule(array $trunk): array
    {
        return [
            'trunk_id' => $trunk['id'] ?? 0,
            'cid_name_prefix' => '',
            'destination_type' => $trunk['inbound_type'] ?? Destination::HANGUP,
            'destination_id' => $trunk['inbound_id'] ?? null,
            'destination_number' => $trunk['inbound_number'] ?? null,
            'schedule_id' => $trunk['inbound_schedule_id'] ?? null,
            'closed_type' => $trunk['inbound_closed_type'] ?? Destination::HANGUP,
            'closed_id' => $trunk['inbound_closed_id'] ?? null,
            'closed_number' => $trunk['inbound_closed_number'] ?? null,
            'holiday_prompt_id' => $trunk['holiday_prompt_id'] ?? null,
        ];
    }

    /**
     * Hat der Trunk ein eigenes Rufziel? Sonst werden Anrufe ohne Regel abgewiesen.
     *
     * @param array<string, mixed> $trunk
     */
    public static function hasTrunkRouting(array $trunk): bool
    {
        if (!isset($trunk['id'])) {
            return false;
        }
        $type = (string) ($trunk['inbound_type'] ?? '');

        return ($type !== '' && $type !== Destination::HANGUP) || ($trunk['inbound_schedule_id'] ?? null) !== null;
    }

    /**
     * @param array<string, mixed> $group
     */
    private function ringGroup(array $group): string
    {
        $id = (int) $group['id'];
        $seconds = max(5, min(300, (int) $group['ring_seconds']));
        $targets = $this->dialStrings($group['members'] ?? []);
        $out = "[tx9-rg-{$id}] ; " . ConfigValue::text((string) $group['name']) . "\n";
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
                    $var = "TX9_RG{$id}";
                    $out .= " same => n,Set(TX9_START=\$[0\${{$var}} % {$count}])\n";
                    $out .= " same => n,Set(GLOBAL({$var})=\$[\${TX9_START} + 1])\n";
                    $out .= " same => n,Goto(o\${TX9_START})\n";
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
        $out = "[tx9-queue-{$id}] ; " . ConfigValue::text((string) $queue['name']) . "\n";
        $out .= "exten => s,1,NoOp(Warteschlange {$id})\n same => n,Answer()\n";
        if ((int) ($queue['record_calls'] ?? 0) === 1) {
            $out .= " same => n,Set(__TX9_FROM_TRUNK=1)\n same => n,Gosub(tx9-record,s,1)\n";
        }
        $join = $this->soundPath(
            ($queue['join_prompt_id'] ?? null) === null ? null : (int) $queue['join_prompt_id'],
        );
        if ($join !== null) {
            $out .= " same => n,Playback({$join})\n";
        }
        $out .= QueueCallbackGenerator::enabled($queue)
            ? self::same($this->callbacks()->waitLines($queue, $wait))
            : " same => n,Queue(tx9-queue-{$id},t,,,{$wait})\n";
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
        $out = "[tx9-ivr-{$id}] ; " . ConfigValue::text((string) $ivr['name']) . "\n";
        if ((int) $ivr['direct_dial'] === 1) {
            $out .= "include => tx9-local\n";
        }
        $out .= "exten => s,1,Answer()\n same => n,Set(TX9_TRIES=0)\n";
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
            $out .= " same => n,Set(TX9_TRIES=\$[\${TX9_TRIES} + 1])\n";
            $out .= " same => n,GotoIf(\$[\${TX9_TRIES} <= {$repeat}]?s,start)\n";
            foreach ($fallback as $line) {
                $out .= " same => n,{$line}\n";
            }
        }

        return $out . "\n";
    }

    /**
     * Geschäftszeiten als Unterprogramm: setzt TX9_OPEN (1 = geöffnet),
     * TX9_HOLIDAY (1 = Feiertag oder Schließtag) und TX9_HOLIDAY_PROMPT
     * (eigene Ansage des Feiertags, sonst leer). Reihenfolge: Tag/Nacht-
     * Umschaltung, eigene Feiertage, gesetzliche Feiertage, Pausen,
     * Öffnungszeiten.
     *
     * @param array<string, mixed> $schedule
     */
    private function schedule(array $schedule): string
    {
        $id = (int) $schedule['id'];
        $key = "tx9/sched{$id}";
        $out = "[tx9-sched-{$id}] ; " . ConfigValue::text((string) $schedule['name']) . "\n";
        $out .= "exten => s,1,Set(TX9_MODE=)\n";
        $out .= " same => n,Set(TX9_HOLIDAY=0)\n";
        $out .= " same => n,Set(TX9_HOLIDAY_PROMPT=)\n";
        $out .= " same => n,ExecIf(\$[\${DB_EXISTS({$key})}]?Set(TX9_MODE=\${DB_RESULT}))\n";
        $out .= " same => n,GotoIf(\$[\"\${TX9_MODE}\" = \"day\"]?open)\n";
        $out .= " same => n,GotoIf(\$[\"\${TX9_MODE}\" = \"night\"]?closed)\n";
        $holidayPrompts = '';
        $hasHolidays = false;
        $holidays = is_array($schedule['holidays'] ?? null) ? $schedule['holidays'] : [];
        if ($holidays !== []) {
            $out .= " same => n,Set(TX9_NOW=\${STRFTIME(\${EPOCH},,%Y-%m-%d %H:%M)})\n";
        }
        foreach ($holidays as $holiday) {
            $windows = BusinessHours::holidayWindows($holiday, $this->data->year);
            if ($windows === []) {
                continue;
            }
            $hasHolidays = true;
            $holidayId = (int) $holiday['id'];
            $path = $this->soundPath(isset($holiday['prompt_id']) ? (int) $holiday['prompt_id'] : null);
            $label = $path === null ? 'holiday' : "hol{$holidayId}";
            $out .= ' ; ' . ConfigValue::text((string) $holiday['name']) . "\n";
            foreach ($windows as [$from, $to]) {
                $out .= " same => n,GotoIf(\$[\$[\"\${TX9_NOW}\" >= \"{$from}\"] & \$[\"\${TX9_NOW}\" < \"{$to}\"]]"
                    . "?{$label})\n";
            }
            if ($path !== null) {
                $holidayPrompts .= " same => n(hol{$holidayId}),Set(TX9_HOLIDAY_PROMPT={$path})\n";
                $holidayPrompts .= " same => n,Goto(holiday)\n";
            }
        }
        $days = BusinessHours::closedDays((int) $schedule['austrian_holidays'] === 1, $this->data->year);
        if ($days !== []) {
            $hasHolidays = true;
            $out .= " same => n,Set(TX9_TODAY=\${STRFTIME(\${EPOCH},,%Y-%m-%d)})\n";
            foreach (array_chunk($days, 20) as $chunk) {
                $out .= " same => n,GotoIf(\$[\${REGEX(\"^(" . implode(
                    '|',
                    $chunk,
                ) . ")\$\" \${TX9_TODAY})}]?holiday)\n";
            }
        }
        foreach (BusinessHours::decode((string) ($schedule['breaks'] ?? '')) as $day => $ranges) {
            foreach ($ranges as [$from, $to]) {
                // Pause: geschlossen, aber kein Feiertag
                $out .= " same => n,GotoIfTime({$from}-{$to}," . BusinessHours::DAYS[$day] . ",*,*?closed)\n";
            }
        }
        foreach (BusinessHours::decode((string) $schedule['hours']) as $day => $ranges) {
            foreach ($ranges as [$from, $to]) {
                $out .= " same => n,GotoIfTime({$from}-{$to}," . BusinessHours::DAYS[$day] . ",*,*?open)\n";
            }
        }
        if ($hasHolidays) {
            // Feiertag oder Schließtag: geschlossen, für die Feiertagsansage gemerkt
            $out .= " same => n,Goto(closed)\n" . $holidayPrompts . " same => n(holiday),Set(TX9_HOLIDAY=1)\n";
        }
        $out .= " same => n(closed),Set(TX9_OPEN=0)\n same => n,Return()\n";
        $out .= " same => n(open),Set(TX9_OPEN=1)\n same => n,Return()\n\n";

        return $out;
    }

    /**
     * Hat einer der Feiertage dieser Geschäftszeiten eine eigene Ansage?
     */
    private function scheduleHasHolidayPrompts(int $scheduleId): bool
    {
        foreach ($this->data->schedules as $schedule) {
            if ((int) $schedule['id'] !== $scheduleId) {
                continue;
            }
            foreach (is_array($schedule['holidays'] ?? null) ? $schedule['holidays'] : [] as $holiday) {
                if ($this->soundPath(isset($holiday['prompt_id']) ? (int) $holiday['prompt_id'] : null) !== null) {
                    return true;
                }
            }
        }

        return false;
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
        $out = "[tx9-from-site-{$id}]\ninclude => tx9-local\n";
        foreach ($this->data->emergencyNumbers() as $emergency) {
            $out .= "exten => {$emergency},1,Goto(tx9-emergency,{$emergency},1)\n";
        }
        if ((int) $site['allow_outbound'] === 1) {
            $out .= "exten => _{$prefix}X.,1,Set(TX9_PERM=2)\n";
            $out .= " same => n,Set(TX9_OUTBOUND_CID=)\n";
            $out .= " same => n,Goto(tx9-outbound,\${EXTEN:1},1)\n";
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
            $out .= "[tx9-queue-{$id}] ; " . ConfigValue::text((string) $queue['name']) . "\n";
            $out .= "strategy={$strategy}\n";
            $out .= 'timeout=' . max(5, (int) $queue['agent_ring_seconds']) . "\n";
            $out .= "retry=5\n";
            $out .= 'wrapuptime=' . max(0, (int) $queue['wrapup_seconds']) . "\n";
            $out .= "maxlen=0\njoinempty=yes\nleavewhenempty=no\nringinuse=no\nautofill=yes\n";
            $out .= "musicclass={$moh}\n";
            $out .= 'announce-position=' . ((int) $queue['announce_position'] === 1 ? 'yes' : 'no') . "\n";
            $frequency = (int) $queue['announce_position'] === 1 ? max(15, (int) $queue['announce_frequency']) : 0;
            $out .= 'announce-frequency=' . $frequency . "\n";
            $out .= 'announce-holdtime=' . ((int) ($queue['announce_holdtime'] ?? 0) === 1 ? 'yes' : 'no') . "\n";
            $periodic = $this->soundPath(
                ($queue['periodic_prompt_id'] ?? null) === null ? null : (int) $queue['periodic_prompt_id'],
            );
            if (QueueCallbackGenerator::enabled($queue)) {
                $out .= $this->callbacks()->queuesConfLines($queue, $periodic);
            } elseif ($periodic !== null) {
                $out .= "periodic-announce={$periodic}\n";
                $out .= 'periodic-announce-frequency=' . max(15, (int) ($queue['periodic_seconds'] ?? 60)) . "\n";
            }
            foreach (array_values($queue['members'] ?? []) as $penalty => $extensionId) {
                $ext = $this->extensionsById[(int) $extensionId] ?? null;
                if ($ext === null) {
                    continue;
                }
                $member = ConfigValue::number((string) $ext['number']);
                $out .= "member => Local/{$member}@tx9-agent/n,{$penalty},{$member},hint:{$member}@tx9-local\n";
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

        return $prompt !== null && $prompt['kind'] === 'moh' ? 'tx9-moh-' . (int) $promptId : null;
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
            $out .= "[tx9-moh-{$id}]\nmode=files\ndirectory=" . $this->soundsDir() . "/moh-{$id}\n\n";
        }

        return $out;
    }
}
