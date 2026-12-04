<?php

declare(strict_types=1);

namespace Cenx\Asterisk;

use Cenx\Telephony\FeatureCodes;
use Cenx\Telephony\Paging;

/**
 * Durchsagen (Paging) und Gegensprechen (Intercom). Teil von ConfigGenerator,
 * reine Funktion.
 *
 *   cenx-autoanswer        Auto-Answer-Header je angerufenem Gerät (Page/Dial Option b):
 *                          Call-Info answer-after=0 (Yealink, Grandstream, Snom, Linphone),
 *                          Alert-Info info=alert-autoanswer (Snom, Yealink, ältere Geräte),
 *                          X-CENX-Autoanswer page|intercom (Webclient)
 *   cenx-page-<id>         Durchsage-Gruppe: Berechtigung prüfen, eigene Geräte auslassen,
 *                          Page() an alle Geräte (Unicast) bzw. MulticastRTP + Browser/Apps
 *   cenx-intercom          Funktionscode (Standard *5) + Nummer: prüfen und weiter
 *   cenx-intercom-target   Ziel-Nebenstelle => Dial mit Auto-Answer, beide sprechen;
 *                          Nummer einer Durchsage-Gruppe => deren Durchsage
 *
 * Erweiterung für PTT-Sprechgruppen (Lastenheft M-PTT-02/03): dieselbe Tabelle mit
 * Strategie 'ptt'. members() liefert die Geräte, cenx-autoanswer holt sie ohne Klingeln
 * herein; statt Page() gehen alle in einen ConfBridge-Raum (Profil mit startmuted=yes),
 * das Sprechrecht vergibt der Webclient über die vorhandene Konferenzsteuerung (Stumm
 * an/aus), priority wird die Vorrangstufe für die Übernahme des Sprechrechts.
 */
final class PagingGenerator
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
     * Zeilen in cenx-internal: Gegensprechen per Funktionscode.
     */
    public function internalLines(): string
    {
        $code = $this->features->code(FeatureCodes::INTERCOM);
        $skip = strlen($code);

        return "exten => _{$code}X.,1,Set(CENX_IC_TARGET=\${FILTER(0123456789,\${EXTEN:{$skip}})})\n"
            . " same => n,Goto(cenx-intercom,s,1)\n";
    }

    /**
     * Zeilen in cenx-local: Nummern der Durchsage-Gruppen.
     */
    public function localLines(): string
    {
        $out = '';
        foreach ($this->data->pagingGroups as $group) {
            $number = ConfigValue::number((string) $group['number']);
            $out .= "exten => {$number},1,Goto(cenx-page-" . (int) $group['id'] . ",s,1)\n";
        }

        return $out;
    }

    public function contexts(): string
    {
        $out = self::autoAnswerContext() . $this->intercomContexts();
        foreach ($this->data->pagingGroups as $group) {
            $out .= $this->pageContext($group);
        }

        return $out;
    }

    /**
     * Header nur an PJSIP-Kanälen; ein MulticastRTP-Kanal läuft einfach durch.
     */
    public static function autoAnswerContext(): string
    {
        $out = "[cenx-autoanswer]\n";
        foreach (['s' => 'page', 'page' => 'page', 'intercom' => 'intercom'] as $exten => $kind) {
            $out .= "exten => {$exten},1,GotoIf(\$[\"\${CHANNEL(channeltype)}\" != \"PJSIP\"]?done)\n";
            $out .= " same => n,Set(PJSIP_HEADER(add,Call-Info)=<sip:cenx>\\;answer-after=0)\n";
            $out .= " same => n,Set(PJSIP_HEADER(add,Alert-Info)=<http://cenx>\\;info=alert-autoanswer\\;delay=0)\n";
            $out .= " same => n,Set(PJSIP_HEADER(add,X-CENX-Autoanswer)={$kind})\n";
            $out .= " same => n(done),Return()\n";
        }

        return $out . "\n";
    }

    private function intercomContexts(): string
    {
        $own = '${FILTER(0123456789,${CENX_EXTENSION})}';
        $out = "[cenx-intercom]\n";
        $out .= "exten => s,1,GotoIf(\$[\"{$own}\" = \"\" | \"\${CENX_IC_TARGET}\" = \"\""
            . " | \"\${CENX_IC_TARGET}\" = \"{$own}\"]?denied)\n";
        $out .= " same => n,GotoIf(\$[!\${DIALPLAN_EXISTS(cenx-intercom-target,\${CENX_IC_TARGET},1)}]?denied)\n";
        $out .= " same => n,Goto(cenx-intercom-target,\${CENX_IC_TARGET},1)\n";
        $out .= " same => n(denied),Answer()\n same => n,Playback(access-denied)\n same => n,Hangup()\n\n";

        $out .= "[cenx-intercom-target]\n";
        foreach ($this->extensionsById as $ext) {
            $number = ConfigValue::number((string) $ext['number']);
            $out .= "exten => {$number},1,NoOp(Gegensprechen mit {$number})\n";
            $out .= (int) ($ext['do_not_disturb'] ?? 0) === 1
                ? " same => n,Busy(5)\n"
                : ' same => n,Dial(' . ConfigGenerator::dialTarget($ext) . ",20,ib(cenx-autoanswer^intercom^1))\n"
                    . " same => n,Hangup()\n";
        }
        foreach ($this->data->pagingGroups as $group) {
            $out .= 'exten => ' . ConfigValue::number((string) $group['number'])
                . ',1,Goto(cenx-page-' . (int) $group['id'] . ",s,1)\n";
        }

        return $out . "\n";
    }

    /**
     * @param array<string, mixed> $group
     */
    private function pageContext(array $group): string
    {
        $id = (int) $group['id'];
        $multicast = (string) $group['mode'] === Paging::MULTICAST
            && (string) ($group['multicast_address'] ?? '') !== '';
        $own = '${FILTER(0123456789,${CENX_EXTENSION})}';
        $out = "[cenx-page-{$id}] ; " . ConfigValue::text((string) $group['name']) . "\n";
        $out .= 'exten => s,1,NoOp(Durchsage ' . ConfigValue::text((string) $group['name']) . ")\n";

        $senders = $this->numbers($group['senders'] ?? []);
        if ($senders !== []) {
            $test = implode(' | ', array_map(static fn (string $n): string => "\"{$own}\" = \"{$n}\"", $senders));
            $out .= " same => n,GotoIf(\$[{$test}]?allowed)\n";
            $out .= " same => n,Answer()\n same => n,Playback(access-denied)\n same => n,Hangup()\n";
            $out .= " same => n(allowed),NoOp()\n";
        }
        $out .= ' same => n,Set(TIMEOUT(absolute)=' . max(10, min(3600, (int) ($group['max_seconds'] ?? 120))) . ")\n";

        // Ziele einzeln sammeln, damit die eigenen Geräte des Sprechers nicht mitklingeln
        $out .= " same => n,Set(CENX_PAGE=)\n";
        if ($multicast) {
            $out .= ' same => n,Set(CENX_PAGE=&' . self::multicastTarget($group) . ")\n";
        }
        foreach (array_map('intval', $group['members'] ?? []) as $extensionId) {
            $ext = $this->extensionsById[$extensionId] ?? null;
            if ($ext === null || (int) ($ext['do_not_disturb'] ?? 0) === 1) {
                continue;
            }
            $devices = explode('&', ConfigGenerator::dialTarget($ext));
            if ($multicast) {
                // Tischtelefone hören auf der Multicast-Adresse mit
                if ((int) ($group['include_soft'] ?? 1) !== 1) {
                    continue;
                }
                array_shift($devices);
            }
            if ($devices === []) {
                continue;
            }
            $number = ConfigValue::number((string) $ext['number']);
            $out .= " same => n,ExecIf(\$[\"{$own}\" != \"{$number}\"]?Set(CENX_PAGE=\${CENX_PAGE}&"
                . implode('&', $devices) . "))\n";
        }
        $out .= " same => n,GotoIf(\$[\"\${CENX_PAGE}\" = \"\"]?empty)\n";
        $out .= ' same => n,Page(${CENX_PAGE:1},' . $this->pageOptions($group, $multicast) . ",20)\n";
        $out .= " same => n,Hangup()\n";
        $out .= " same => n(empty),Congestion(3)\n\n";

        return $out;
    }

    /**
     * MulticastRTP/basic/<Adresse>:<Port>//c(<codec>)
     *
     * @param array<string, mixed> $group
     */
    public static function multicastTarget(array $group): string
    {
        $address = Paging::assertMulticastAddress((string) $group['multicast_address']);
        $port = (int) $group['multicast_port'];
        if ($port < 1024 || $port > 65534) {
            throw new \InvalidArgumentException('Ungültiger Multicast-Port');
        }
        $codec = Paging::CODECS[Paging::codec((string) ($group['codec'] ?? 'g722'))][0];

        return "MulticastRTP/basic/{$address}:{$port}//c({$codec})";
    }

    /**
     * i: Umleitungen der Ziele nicht folgen, s: Geräte im Gespräch auslassen,
     * d: Gegensprechen, q: ohne Hinweiston, b: Auto-Answer-Header je Gerät.
     *
     * @param array<string, mixed> $group
     */
    private function pageOptions(array $group, bool $multicast): string
    {
        $options = 'i';
        // Der Multicast-Kanal hat keinen Gerätezustand, mit s würde er immer ausgelassen
        if (!$multicast && (int) ($group['skip_busy'] ?? 1) === 1) {
            $options .= 's';
        }
        if (!$multicast && (int) ($group['duplex'] ?? 0) === 1) {
            $options .= 'd';
        }
        if ((int) ($group['tone'] ?? 1) !== 1) {
            $options .= 'q';
        }

        return $options . 'b(cenx-autoanswer^page^1)';
    }

    /**
     * @param list<int|string> $ids
     * @return list<string>
     */
    private function numbers(array $ids): array
    {
        $out = [];
        foreach (array_map('intval', $ids) as $id) {
            if (isset($this->extensionsById[$id])) {
                $out[] = ConfigValue::number((string) $this->extensionsById[$id]['number']);
            }
        }

        return $out;
    }

    /**
     * Multicast-Kanäle, auf denen das Tischtelefon einer Nebenstelle mithört, nach
     * Priorität. Für die Provisionierung.
     *
     * @param list<array<string, mixed>> $groups mit members
     * @return list<array{address: string, port: int, label: string, codec: string, priority: int}>
     */
    public static function listenChannels(array $groups, int $extensionId): array
    {
        $out = [];
        foreach ($groups as $group) {
            if (
                (string) $group['mode'] !== Paging::MULTICAST
                || (string) ($group['multicast_address'] ?? '') === ''
                || !in_array($extensionId, array_map('intval', $group['members'] ?? []), true)
            ) {
                continue;
            }
            $out[] = [
                'address' => (string) $group['multicast_address'],
                'port' => (int) $group['multicast_port'],
                'label' => (string) $group['name'],
                'codec' => Paging::codec((string) ($group['codec'] ?? 'g722')),
                'priority' => (int) ($group['priority'] ?? 5),
            ];
        }
        usort($out, static fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);

        return $out;
    }
}
