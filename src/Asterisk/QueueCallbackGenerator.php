<?php

declare(strict_types=1);

namespace Tx9\Asterisk;

/**
 * Rückruf statt Warten für Warteschlangen. Teil von FeatureGenerator, reine Funktion.
 *
 * Ablauf:
 *   1. Der Anrufer wartet in Abschnitten (tx9-queue-<id>). Nach jedem Abschnitt hört er das
 *      Angebot und kann die Taste drücken; danach geht er an seinen alten Platz zurück
 *      (Queue() mit Position = QUEUEPOSITION). Die Taste wirkt auch, während er wartet
 *      (context= in queues.conf, Kontext tx9-qcb-key-<id>).
 *   2. tx9-qcb-<id> klärt die Rückrufnummer (Rufnummer bestätigen oder eintippen) und legt
 *      eine Anforderung req-<uniqueid>.txt ab. Der Anrufer legt auf.
 *   3. bin/tx9 queue:callbacks übernimmt die Anforderung und stellt einen Platzhalter
 *      Local/<rückruf>-<platz>-<nummer>@tx9-qcb-wait-<id> an denselben Platz in die Schlange.
 *   4. Nimmt ein Agent den Platzhalter an, wählt tx9-qcb-dial-<id> die Nummer des Anrufers;
 *      der Agent hört so lange Freizeichen. Ergebnisse landen in dial-<rückruf>.txt
 *      und wait-<rückruf>.txt; die Wiederholungen plant TX9.
 */
final class QueueCallbackGenerator
{
    public const DEFAULT_SPOOL_DIR = '/var/spool/asterisk/tx9-callback';

    /**
     * @param array<string, string> $settings
     */
    public function __construct(
        private readonly FeatureGenerator $features,
        private readonly array $settings,
    ) {
    }

    /**
     * @param array<string, mixed> $queue
     */
    public static function enabled(array $queue): bool
    {
        return (int) ($queue['callback_enabled'] ?? 0) === 1;
    }

    /**
     * @param array<string, mixed> $queue
     */
    public static function key(array $queue): string
    {
        $key = (string) ($queue['callback_key'] ?? '1');

        return preg_match('/^[0-9*#]$/', $key) === 1 ? $key : '1';
    }

    public function spoolDir(): string
    {
        $path = $this->settings['queue_callback_dir'] ?? self::DEFAULT_SPOOL_DIR;
        if (!preg_match('#^/[A-Za-z0-9_./-]+$#', $path)) {
            throw new \InvalidArgumentException("Ungültiger Pfad: {$path}");
        }

        return rtrim($path, '/');
    }

    /**
     * Warten in tx9-queue-<id>: wie bisher ein Queue(), aber mit Marke „wait“, an die ein Anrufer
     * zurückkehrt, wenn er die Rückrufnummer nicht eingeben konnte (dann an seinen alten Platz
     * und nur noch mit der restlichen Wartezeit). Endet in der Marke „timeout“ (Überlaufziel).
     *
     * @param array<string, mixed> $queue
     * @return list<string>
     */
    public function waitLines(array $queue, int $maxWait): array
    {
        $id = (int) $queue['id'];

        return [
            'Set(TX9_QSTART=${EPOCH})',
            'Set(TX9_QPOS=)',
            "(wait)Set(TX9_QLEFT=\$[{$maxWait} - (\${EPOCH} - \${TX9_QSTART})])",
            // Queue() mit Zeit 0 würde unbegrenzt warten
            'GotoIf($[${TX9_QLEFT} < 1]?timeout)',
            "Queue(tx9-queue-{$id},t,,,\${TX9_QLEFT},,,,,\${TX9_QPOS})",
            '(timeout)NoOp(Warteschlange verlassen: ${QUEUESTATUS})',
        ];
    }

    /**
     * Ansage mit dem Angebot (periodic-announce): eigene Ansage oder die aus Systemansagen
     * zusammengesetzte „to call this number press <Taste>“ (siehe buildOfferSound()).
     *
     * @param array<string, mixed> $queue
     */
    public function offerPrompt(array $queue): string
    {
        return $this->features->soundPath(self::promptId($queue['callback_prompt_id'] ?? null))
            ?? $this->features->soundsDir() . '/' . self::offerSoundName(
                ConfigGenerator::promptLanguage($this->settings),
                self::key($queue),
            );
    }

    /** Dateiname ohne Endung der zusammengesetzten Angebotsansage */
    public static function offerSoundName(string $language, string $key): string
    {
        $code = match ($key) {
            '*' => 'star',
            '#' => 'pound',
            default => $key,
        };

        return 'callback-offer-' . preg_replace('/[^a-z_]/', '', strtolower($language)) . '-' . $code;
    }

    /** Teile der Angebotsansage aus den Systemansagen von Asterisk */
    public static function offerParts(string $key): array
    {
        return ['to-call-this-number', 'vm-press', self::digitSound($key)];
    }

    /**
     * Angebotsansage aus Systemansagen zusammensetzen. GSM-Dateien sind Rohdaten ohne Kopf
     * und lassen sich deshalb einfach aneinanderhängen. Erst die eingestellte Sprache, sonst
     * Englisch; false, wenn ein Teil fehlt.
     *
     * @param list<string> $systemSoundDirs z. B. /usr/share/asterisk/sounds
     */
    public static function buildOfferSound(array $systemSoundDirs, string $language, string $key, string $target): bool
    {
        $file = rtrim($target, '/') . '/' . self::offerSoundName($language, $key) . '.gsm';
        if (is_file($file) && filesize($file) > 0) {
            return true;
        }
        foreach (array_unique([$language, 'en']) as $lang) {
            foreach ($systemSoundDirs as $dir) {
                $audio = '';
                foreach (self::offerParts($key) as $part) {
                    $path = rtrim($dir, '/') . "/{$lang}/{$part}.gsm";
                    $chunk = is_file($path) ? @file_get_contents($path) : false;
                    if ($chunk === false || $chunk === '') {
                        continue 2;
                    }
                    $audio .= $chunk;
                }
                $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
                if (@file_put_contents($tmp, $audio) === false) {
                    return false;
                }
                chmod($tmp, 0640);

                return rename($tmp, $file);
            }
        }

        return false;
    }

    private static function digitSound(string $key): string
    {
        return match ($key) {
            '*' => 'digits/star',
            '#' => 'digits/pound',
            default => 'digits/' . $key,
        };
    }

    private static function promptId(mixed $value): ?int
    {
        return $value === null || $value === '' || !ctype_digit((string) $value) ? null : (int) $value;
    }

    /**
     * Zeilen für queues.conf: Taste während der Wartezeit und das Angebot als wiederkehrende
     * Ansage. Mit eigener wiederkehrender Ansage wechseln sich beide ab.
     *
     * @param array<string, mixed> $queue
     */
    public function queuesConfLines(array $queue, ?string $periodic): string
    {
        if (!self::enabled($queue)) {
            return '';
        }
        $offer = max(10, min(600, (int) ($queue['callback_offer_seconds'] ?? 30)));
        $announce = $periodic === null ? $this->offerPrompt($queue) : $periodic . ',' . $this->offerPrompt($queue);

        return 'context=tx9-qcb-key-' . (int) $queue['id'] . "\n"
            . "periodic-announce={$announce}\n"
            . "periodic-announce-frequency={$offer}\n"
            . "periodic-announce-startdelay={$offer}\n";
    }

    /**
     * @param list<array<string, mixed>> $queues
     */
    public function contexts(array $queues): string
    {
        $out = '';
        $any = false;
        foreach ($queues as $queue) {
            if (!self::enabled($queue)) {
                continue;
            }
            $any = true;
            $out .= $this->queueContexts($queue);
        }
        if (!$any) {
            return '';
        }
        $dir = $this->spoolDir();
        // Ergebnis je Seite des Platzhalters, eine Zeile in einem Schritt (wie beim Fax)
        $out .= "[tx9-qcb-waitend]\n";
        $out .= "exten => s,1,Set(FILE({$dir}/wait-\${TX9_CBID}.txt)=queuestatus=\${QUEUESTATUS}|end=1)\n";
        $out .= " same => n,Return()\n\n";
        // Läuft auf dem Kanal des Agenten, bevor er verbunden wird: Local/<nebenstelle>@tx9-agent
        $out .= "[tx9-qcb-agent]\n";
        $out .= "exten => s,1,Set(TX9_CBA=\${CUT(CHANNEL,@,1)})\n";
        $out .= " same => n,Set(FILE({$dir}/agent-\${TX9_CBID}.txt)=\${FILTER(0123456789,\${CUT(TX9_CBA,/,2)})})\n";
        $out .= " same => n,Return()\n\n";
        $out .= "[tx9-qcb-dialend]\n";
        $out .= "exten => s,1,Set(FILE({$dir}/dial-\${TX9_CBID}.txt)=answered=1|agent=\${TX9_CBAGENT}"
            . "|dialstatus=\${DIALSTATUS}|end=1)\n";
        $out .= " same => n,Return()\n\n";

        return $out;
    }

    /**
     * @param array<string, mixed> $queue
     */
    private function queueContexts(array $queue): string
    {
        $id = (int) $queue['id'];
        $name = ConfigValue::text((string) $queue['name']);
        $key = self::key($queue);
        $dir = $this->spoolDir();

        // Taste während der Wartezeit: Platz merken, dann wie nach dem Angebot
        $out = "[tx9-qcb-key-{$id}] ; {$name}\n";
        $out .= "exten => {$key},1,Set(TX9_QPOS=\${QUEUEPOSITION})\n";
        $out .= " same => n,Goto(tx9-qcb-{$id},s,1)\n\n";

        // Rückrufnummer klären und Anforderung ablegen
        $confirm = $this->features->soundPath(self::promptId($queue['callback_confirm_prompt_id'] ?? null))
            ?? 'auth-thankyou&vm-goodbye';
        $out .= "[tx9-qcb-{$id}] ; Rueckruf {$name}\n";
        $out .= "exten => s,1,Set(TX9_CBNUM=\${FILTER(0123456789+,\${CALLERID(num)})})\n";
        $out .= FeatureGenerator::same([
            'Set(TX9_QWAITED=$[${EPOCH} - 0${TX9_QSTART}])',
            'Set(TX9_CBTRIES=0)',
            'GotoIf($[${LEN(${TX9_CBNUM})} < 3]?enter)',
            // Rufnummer ansagen und bestätigen lassen
            'Playback(you-entered)',
            'SayDigits(${FILTER(0123456789,${TX9_CBNUM})})',
            'Read(TX9_CBOK,if-correct-press&digits/1,1,,1,5)',
            'GotoIf($["${TX9_CBOK}" = "1"]?save)',
            '(enter)Set(TX9_CBTRIES=$[${TX9_CBTRIES} + 1])',
            "GotoIf(\$[\${TX9_CBTRIES} > 2]?tx9-queue-{$id},s,wait)",
            'Read(TX9_CBNUM,vm-enter-num-to-call,20,,1,10)',
            'Set(TX9_CBNUM=${FILTER(0123456789,${TX9_CBNUM})})',
            'GotoIf($[${LEN(${TX9_CBNUM})} < 3]?enter)',
            'Playback(you-entered)',
            'SayDigits(${TX9_CBNUM})',
            'Read(TX9_CBOK,if-correct-press&digits/1,1,,1,5)',
            'GotoIf($["${TX9_CBOK}" != "1"]?enter)',
            '(save)Set(TX9_CBUID=${FILTER(0123456789.,${UNIQUEID})})',
            "Set(FILE({$dir}/req-\${TX9_CBUID}.txt)=queue={$id}|number=\${TX9_CBNUM}"
                . '|caller=${FILTER(0123456789+,${CALLERID(num)})}|position=${FILTER(0123456789,${TX9_QPOS})}'
                . '|waited=${TX9_QWAITED}|uniqueid=${TX9_CBUID}|end=1)',
            "Playback({$confirm})",
            'Hangup()',
        ]);
        $out .= "\n";

        // Platzhalter in der Schlange: Durchwahl <rückruf>-<platz>-<nummer>
        $expire = max(5, min(1440, (int) ($queue['callback_expire_minutes'] ?? 120))) * 60;
        $label = ConfigValue::text(FeatureGenerator::safeName(t('Rückruf')));
        $out .= "[tx9-qcb-wait-{$id}]\n";
        // __: der Agent-Kanal erbt die Nummer des Rückrufs (für tx9-qcb-agent)
        $out .= "exten => _X.,1,Set(__TX9_CBID=\${FILTER(0123456789,\${CUT(EXTEN,-,1)})})\n";
        $out .= FeatureGenerator::same([
            'Set(TX9_CBPOS=${FILTER(0123456789,${CUT(EXTEN,-,2)})})',
            'Set(CHANNEL(hangup_handler_push)=tx9-qcb-waitend,s,1)',
            'Set(CALLERID(num)=${FILTER(0123456789,${CUT(EXTEN,-,3)})})',
            "Set(CALLERID(name)={$label} \${CALLERID(num)})",
            "Queue(tx9-queue-{$id},,,,{$expire},,,tx9-qcb-agent,,\${IF(\$[0\${TX9_CBPOS} > 0]?\${TX9_CBPOS}:)})",
            'Hangup()',
        ]);
        $out .= "\n";

        // Agent hat angenommen: Anrufer wählen, der Agent hört Freizeichen
        $out .= "[tx9-qcb-dial-{$id}]\n";
        $out .= "exten => _X.,1,Set(TX9_CBID=\${FILTER(0123456789,\${CUT(EXTEN,-,1)})})\n";
        $out .= FeatureGenerator::same([
            'Set(TX9_CBNUM=${FILTER(0123456789,${CUT(EXTEN,-,2)})})',
            "Set(TX9_CBAGENT=\${FILTER(0123456789,\${FILE({$dir}/agent-\${TX9_CBID}.txt)})})",
            'Set(CHANNEL(hangup_handler_push)=tx9-qcb-dialend,s,1)',
            "Set(FILE({$dir}/dial-\${TX9_CBID}.txt)=answered=1|agent=\${TX9_CBAGENT})",
            'Playback(pls-wait-connect-call)',
            "Dial(Local/\${TX9_CBID}-\${TX9_CBNUM}@tx9-qcb-out-{$id}/n,45,r(ring))",
            'Hangup()',
        ]);
        $out .= "\n";

        // Anrufer wählen: intern direkt, sonst wie eine Nebenstelle über die ausgehenden Regeln
        $permission = NumberClass::tryFrom((string) ($queue['callback_permission'] ?? '')) ?? NumberClass::National;
        $callerId = (string) ($queue['callback_caller_id'] ?? '');
        $callerId = preg_match('/^\+?[0-9]{3,20}$/', $callerId) === 1 ? $callerId : '';
        $out .= "[tx9-qcb-out-{$id}]\n";
        $out .= "exten => _X.,1,Set(TX9_CBNUM=\${FILTER(0123456789,\${CUT(EXTEN,-,2)})})\n";
        $out .= FeatureGenerator::same([
            'GotoIf($["${TX9_CBNUM:0:1}" != "0"]?tx9-local,${TX9_CBNUM},1)',
            'Set(TX9_PERM=' . $permission->level() . ')',
            "Set(TX9_OUTBOUND_CID={$callerId})",
            'Set(TX9_EXTENSION=)',
            'Set(TX9_CLIR=0)',
            'Set(TX9_RECORD=' . ((int) ($queue['record_calls'] ?? 0) === 1 ? '1' : '0') . ')',
            'Goto(tx9-outbound,${TX9_CBNUM},1)',
        ]);

        return $out . "\n";
    }
}
