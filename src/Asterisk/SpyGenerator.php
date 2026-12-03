<?php

declare(strict_types=1);

namespace Cenx\Asterisk;

use Cenx\Telephony\SpyMode;
use Cenx\Telephony\Supervision;

/**
 * Mithören, Flüstern und Aufschalten (ChanSpy). Teil von ConfigGenerator.
 *
 * Gewählt wird Funktionscode + Nebenstelle, z. B. *90201. Der Wählplan prüft:
 *   - CENX_SPY (set_var am Endpunkt der Teamleitung) erlaubt die gewählte Stufe,
 *   - das Ziel steht in cenx-spy-acl-<eigene Nummer> (erlaubte Ziele),
 *   - das Ziel steht in cenx-spy-chan (nicht geschützt) und ist nicht die eigene Nummer.
 * Erst dann startet ChanSpy auf allen Geräten der Ziel-Nebenstelle
 * (Tischtelefon und Browser haben denselben Namensanfang PJSIP/<SIP-Benutzer>).
 */
final class SpyGenerator
{
    /**
     * @param array<int, array<string, mixed>> $extensionsById nur aktive Nebenstellen
     */
    public function __construct(
        private readonly PbxData $data,
        private readonly array $extensionsById,
        private readonly FeatureGenerator $features,
    ) {
    }

    /**
     * Variable für den Endpunkt; null, wenn die Nebenstelle nicht mithören darf.
     *
     * @param array<string, mixed> $ext
     */
    public static function setVar(array $ext): ?string
    {
        $mode = SpyMode::fromRow($ext);

        return $mode === SpyMode::None ? null : 'CENX_SPY=' . $mode->level();
    }

    /**
     * Funktionscodes in cenx-internal.
     */
    public function internalLines(): string
    {
        $out = '';
        foreach ([SpyMode::Listen, SpyMode::Whisper, SpyMode::Barge] as $mode) {
            $code = $this->features->code((string) $mode->featureCode());
            $skip = strlen($code);
            $out .= "exten => _{$code}X.,1,Set(CENX_SPY_TARGET=\${FILTER(0123456789,\${EXTEN:{$skip}})})\n";
            $out .= " same => n,Set(CENX_SPY_MODE={$mode->level()})\n";
            $out .= " same => n,Goto(cenx-spy,s,1)\n";
        }

        return $out;
    }

    public function contexts(): string
    {
        $own = '${FILTER(0123456789,${CENX_EXTENSION})}';
        $out = "[cenx-spy]\n";
        $out .= "exten => s,1,Answer()\n";
        $out .= " same => n,GotoIf(\$[\"{$own}\" = \"\" | 0\${CENX_SPY} < 0\${CENX_SPY_MODE}]?denied)\n";
        $out .= " same => n,GotoIf(\$[\"\${CENX_SPY_TARGET}\" = \"\" | \"\${CENX_SPY_TARGET}\" = \"{$own}\"]?denied)\n";
        $out .= " same => n,GotoIf(\$[!\${DIALPLAN_EXISTS(cenx-spy-acl-{$own},\${CENX_SPY_TARGET},1)}]?denied)\n";
        $out .= " same => n,GotoIf(\$[!\${DIALPLAN_EXISTS(cenx-spy-chan,\${CENX_SPY_TARGET},1)}]?denied)\n";
        $out .= " same => n,Gosub(cenx-spy-chan,\${CENX_SPY_TARGET},1)\n";
        $out .= " same => n,Goto(mode\${CENX_SPY_MODE})\n";
        foreach ([SpyMode::Listen, SpyMode::Whisper, SpyMode::Barge] as $mode) {
            $out .= " same => n(mode{$mode->level()}),ChanSpy(\${CENX_SPY_CHAN},{$mode->chanSpyOptions()})\n";
            $out .= " same => n,Hangup()\n";
        }
        $out .= " same => n(denied),Playback(access-denied)\n same => n,Hangup()\n\n";

        // Ziel-Nebenstelle => Kanalname; geschützte Nebenstellen fehlen hier.
        $out .= "[cenx-spy-chan]\n";
        foreach ($this->extensionsById as $ext) {
            if ((int) ($ext['spy_protected'] ?? 0) === 1) {
                continue;
            }
            $number = ConfigValue::number((string) $ext['number']);
            $out .= "exten => {$number},1,Set(CENX_SPY_CHAN=PJSIP/" . ConfigGenerator::endpointName($ext) . ")\n";
            $out .= " same => n,Return()\n";
        }
        $out .= "\n";

        $groupMembers = [];
        foreach ($this->data->groups as $group) {
            $groupMembers[(int) $group['id']] = array_map('intval', $group['members'] ?? []);
        }
        foreach ($this->extensionsById as $id => $ext) {
            $allowed = Supervision::allowedTargets(
                $ext,
                array_values($this->extensionsById),
                $this->data->spyTargets[$id] ?? [],
                $this->data->spyGroups[$id] ?? [],
                $groupMembers,
            );
            if ($allowed === []) {
                continue;
            }
            $out .= '[cenx-spy-acl-' . ConfigValue::number((string) $ext['number']) . "]\n";
            foreach ($allowed as $targetId) {
                $out .= 'exten => ' . ConfigValue::number((string) $this->extensionsById[$targetId]['number'])
                    . ",1,Return()\n";
            }
            $out .= "\n";
        }

        return $out;
    }
}
