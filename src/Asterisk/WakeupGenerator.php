<?php

declare(strict_types=1);

namespace Tx9\Asterisk;

use Tx9\Reception\WakeupCalls;
use Tx9\Reception\WakeupSettings;

/**
 * Weckrufe für den Empfang. Teil von ConfigGenerator.
 *
 *   tx9-wakeup-ring  Local/<nr>@tx9-wakeup-ring/n: klingelt auf allen Geräten der
 *                    Nebenstelle, auch bei „Nicht stören“ (ein Weckruf soll wecken)
 *   tx9-wakeup       nach dem Abheben: Ansage, Taste 1 bestätigt, Taste 2 schlummert.
 *                    Das Ergebnis steht in der Asterisk-Datenbank tx9-wakeup/<id>,
 *                    bin/tx9 wakeup:run liest es aus (WakeupCalls::run).
 *
 * Ansage: eigene aus der Ansagen-Bibliothek (Einstellungen > Weckrufe), sonst die
 * mitgelieferten Asterisk-Ansagen this-is-yr-wakeup-call und to-confirm-wakeup.
 */
final class WakeupGenerator
{
    /**
     * @param array<int, array<string, mixed>> $extensionsById nur aktive Nebenstellen
     * @param array<string, string> $settings
     */
    public function __construct(
        private readonly array $extensionsById,
        private readonly FeatureGenerator $features,
        private readonly array $settings,
    ) {
    }

    public function contexts(): string
    {
        if ($this->extensionsById === []) {
            return '';
        }
        $wakeup = WakeupSettings::fromSettings($this->settings);
        $name = ConfigValue::text($this->settings['wakeup_caller_name'] ?? 'Weckruf');

        $out = "[tx9-wakeup-ring]\n";
        foreach ($this->extensionsById as $ext) {
            $number = ConfigValue::number((string) $ext['number']);
            $out .= "exten => {$number},1,Set(CALLERID(all)=\"{$name}\" <{$number}>)\n";
            $out .= ' same => n,Dial(' . ConfigGenerator::dialTarget($ext) . ",{$wakeup->ringSeconds})\n";
            $out .= " same => n,Hangup()\n";
        }

        $family = WakeupCalls::DB_FAMILY;
        $prompt = $this->features->soundPath($wakeup->promptId);
        // Eigene Ansage sagt alles selbst; sonst Weckruf-Ansage und „zum Bestätigen 1“
        $menu = $prompt ?? 'this-is-yr-wakeup-call&to-confirm-wakeup&press-1';
        $out .= "\n[tx9-wakeup]\n";
        $out .= "exten => s,1,Answer()\n";
        $out .= " same => n,Set(TX9_WAKEUP_ID=\${FILTER(0123456789,\${TX9_WAKEUP})})\n";
        $out .= " same => n,GotoIf(\$[\"\${TX9_WAKEUP_ID}\" = \"\"]?end)\n";
        $out .= " same => n,Set(DB({$family}/\${TX9_WAKEUP_ID})=answered)\n";
        $out .= " same => n,Wait(1)\n";
        $out .= " same => n,Set(TX9_TRY=0)\n";
        $out .= " same => n(again),Set(TX9_TRY=\$[\${TX9_TRY} + 1])\n";
        $out .= " same => n,Read(TX9_KEY,{$menu},1,,1,6)\n";
        $out .= " same => n,GotoIf(\$[\"\${TX9_KEY}\" = \"1\"]?ok)\n";
        $out .= " same => n,GotoIf(\$[\"\${TX9_KEY}\" = \"2\"]?snooze)\n";
        $out .= " same => n,GotoIf(\$[\${TX9_TRY} < 3]?again)\n";
        $out .= " same => n(end),Hangup()\n";
        $out .= " same => n(ok),Set(DB({$family}/\${TX9_WAKEUP_ID})=confirmed)\n";
        $out .= " same => n,Playback(auth-thankyou)\n";
        $out .= " same => n,Hangup()\n";
        $out .= " same => n(snooze),Set(DB({$family}/\${TX9_WAKEUP_ID})=snooze)\n";
        $out .= " same => n,Playback(beep)\n";
        $out .= " same => n,Hangup()\n\n";

        return $out;
    }
}
