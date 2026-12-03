<?php

declare(strict_types=1);

namespace Cenx\Asterisk;

use Cenx\Telephony\FollowMe;

/**
 * Follow Me im Wählplan der Nebenstelle. Teil von ConfigGenerator.
 *
 * Statt nur die eigenen Geräte klingeln zu lassen, klingeln danach die
 * Follow-Me-Ziele nacheinander, oder alles gleichzeitig. Interne Ziele
 * klingeln direkt auf ihren Geräten (ohne deren Umleitung und Mailbox, sonst
 * nähme deren Mailbox den Anruf an). Externe Ziele wählen über
 * cenx-followme-<nr> mit der Berechtigung der Nebenstelle; auf Wunsch muss
 * der Angerufene mit Taste 1 annehmen, damit keine Handy-Mailbox den Anruf
 * schluckt. Mit dem Funktionscode (cenx/fmoff/<nr>) lässt es sich am
 * Telefon vorübergehend aus- und wieder einschalten.
 */
final class FollowMeGenerator
{
    /** @var array<string, array<string, mixed>> */
    private array $byNumber = [];

    /**
     * @param array<int, array<string, mixed>> $extensionsById nur aktive Nebenstellen
     */
    public function __construct(
        private readonly PbxData $data,
        private readonly array $extensionsById,
        private readonly string $outboundPrefix,
    ) {
        foreach ($extensionsById as $ext) {
            $this->byNumber[(string) $ext['number']] = $ext;
        }
    }

    /**
     * @param array<string, mixed> $ext
     */
    public function active(array $ext): bool
    {
        return (int) ($ext['followme_enabled'] ?? 0) === 1
            && (int) ($ext['do_not_disturb'] ?? 0) !== 1
            && $this->targets($ext) !== [];
    }

    /**
     * @param array<string, mixed> $ext
     * @return list<array{dial: string, seconds: int, external: bool}>
     */
    private function targets(array $ext): array
    {
        $own = ConfigValue::number((string) $ext['number']);
        $targets = [];
        foreach ($this->data->followMe[(int) ($ext['id'] ?? 0)] ?? [] as $entry) {
            $number = (string) $entry['number'];
            $seconds = max(FollowMe::MIN_SECONDS, min(FollowMe::MAX_SECONDS, (int) $entry['ring_seconds']));
            $internal = $this->byNumber[$number] ?? null;
            if ($internal !== null) {
                if ((string) $internal['number'] === $own || (int) ($internal['do_not_disturb'] ?? 0) === 1) {
                    continue;
                }
                $targets[] = [
                    'dial' => ConfigGenerator::dialTarget($internal),
                    'seconds' => $seconds,
                    'external' => false,
                ];
                continue;
            }
            if (str_starts_with($number, '+')) {
                $number = $this->outboundPrefix . '00' . substr($number, 1);
            }
            $number = ConfigValue::number($number);
            $targets[] = [
                'dial' => "Local/{$number}@cenx-followme-{$own}/n",
                'seconds' => $seconds,
                'external' => true,
            ];
        }

        return $targets;
    }

    /**
     * Zeilen in cenx-ext-<nr> vor dem normalen Klingeln. Ist Follow Me per
     * Telefon ausgeschaltet, geht es bei (nofm) normal weiter; nimmt niemand
     * ab, geht es zu (noanswer) wie ohne Follow Me.
     *
     * @param array<string, mixed> $ext
     */
    public function lines(array $ext, int $timeout): string
    {
        $number = ConfigValue::number((string) $ext['number']);
        $own = ConfigGenerator::dialTarget($ext);
        $targets = $this->targets($ext);
        $answered = " same => n,ExecIf(\$[\"\${DIALSTATUS}\" = \"ANSWER\"]?Return())\n";

        $out = " same => n,GotoIf(\$[\${DB_EXISTS(cenx/fmoff/{$number})}]?nofm) ; Follow Me\n";
        if (($ext['followme_strategy'] ?? '') === FollowMe::SIMULTANEOUS) {
            $seconds = max($timeout, ...array_column($targets, 'seconds'));
            $out .= ' same => n,Dial(' . implode('&', [$own, ...array_column($targets, 'dial')]) . ",{$seconds},t)\n";
        } else {
            $out .= " same => n,Dial({$own},{$timeout},t)\n";
            foreach ($targets as $target) {
                $out .= $answered;
                $out .= " same => n,Dial({$target['dial']},{$target['seconds']},t)\n";
            }
        }
        $out .= $answered;
        $out .= " same => n,Goto(noanswer)\n";
        $out .= " same => n(nofm),NoOp(Follow Me am Telefon ausgeschaltet)\n";

        return $out;
    }

    /**
     * Funktionscode in cenx-internal: Follow Me der eigenen Nebenstelle aus-
     * bzw. wieder einschalten (ein Piepton = an, zwei = aus).
     */
    public static function toggleLines(string $code): string
    {
        $own = '${FILTER(0123456789,${CENX_EXTENSION})}';
        $out = "exten => {$code},1,Answer()\n";
        $out .= " same => n,GotoIf(\$[\"{$own}\" = \"\"]?denied)\n";
        $out .= " same => n,GotoIf(\$[\${DB_EXISTS(cenx/fmoff/{$own})}]?on)\n";
        $out .= " same => n,Set(DB(cenx/fmoff/{$own})=1)\n";
        $out .= " same => n,Playback(beep&beep)\n same => n,Hangup()\n";
        $out .= " same => n(on),NoOp(\${DB_DELETE(cenx/fmoff/{$own})})\n";
        $out .= " same => n,Playback(beep)\n same => n,Hangup()\n";
        $out .= " same => n(denied),Playback(access-denied)\n same => n,Hangup()\n";

        return $out;
    }

    /**
     * Kontexte für externe Ziele und die Annahme mit Taste 1.
     */
    public function contexts(): string
    {
        $out = '';
        $confirm = false;
        foreach ($this->extensionsById as $ext) {
            if (!$this->active($ext) || !in_array(true, array_column($this->targets($ext), 'external'), true)) {
                continue;
            }
            $number = ConfigValue::number((string) $ext['number']);
            $out .= "[cenx-followme-{$number}]\n";
            if ((int) ($ext['followme_confirm'] ?? 0) === 1) {
                $confirm = true;
                // Wird beim Wählen über den Trunk als Dial-Option angehängt (siehe ConfigGenerator::dialTrunks).
                $out .= "exten => _X.,1,Set(CENX_DIALOPT=U(cenx-fmconfirm))\n";
                $out .= " same => n,Goto(cenx-forward-{$number},\${EXTEN},1)\n\n";
            } else {
                $out .= "exten => _X.,1,Goto(cenx-forward-{$number},\${EXTEN},1)\n\n";
            }
        }
        if ($confirm) {
            // Läuft beim Angerufenen nach dem Abheben: 1 = annehmen, sonst auflegen und weiter klingeln lassen.
            $out .= "[cenx-fmconfirm]\n";
            $out .= "exten => s,1,Read(CENX_FMKEY,followme/options,1,,3,5)\n";
            $out .= " same => n,GotoIf(\$[\"\${CENX_FMKEY}\" = \"1\"]?accept)\n";
            $out .= " same => n,Set(GOSUB_RESULT=CONTINUE)\n";
            $out .= " same => n,Return()\n";
            $out .= " same => n(accept),Return()\n\n";
        }

        return $out;
    }
}
