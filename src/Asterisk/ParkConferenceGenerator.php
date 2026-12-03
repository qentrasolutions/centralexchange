<?php

declare(strict_types=1);

namespace Cenx\Asterisk;

use Cenx\Telephony\Destination;
use Cenx\Telephony\FeatureCodes;

/**
 * Anruf parken (res_parking) und Audio-Konferenzräume (ConfBridge). Teil von
 * ConfigGenerator, reine Funktion.
 *
 * Parken:
 *   res_parking.conf        je Parkplatz ein Parking Lot cenx-lot-<id>
 *   cenx-park-<id>          legt Asterisk selbst an: Parknummer (Park) und
 *                           Positionen (ParkedCall) mit Hinweisen für BLF;
 *                           in cenx-internal eingebunden
 *   cenx-park-timeout-<id>  nicht abgeholt: zurück zum Parkenden, danach Ziel
 *   Funktionscode (Standard *0) parkt im ersten Parkplatz
 *
 * Konferenzen:
 *   confbridge.conf         Profile je Raum und Tastenmenüs
 *   cenx-conf-<id>          PIN-Abfrage, Moderatoren erkennen, ConfBridge
 *                           (Nebenstelle "invited": per Webclient eingeladen)
 */
final class ParkConferenceGenerator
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

    public static function lotName(int $id): string
    {
        return 'cenx-lot-' . $id;
    }

    public static function roomName(int $id): string
    {
        return 'cenx-room-' . $id;
    }

    // ---------------------------------------------------------------- Parken

    public function resParkingConf(string $header): string
    {
        // Wird innerhalb von [general] der Grund-res_parking.conf eingebunden
        $out = $header . "\n";
        foreach ($this->data->parkingLots as $lot) {
            $id = (int) $lot['id'];
            $start = (int) ConfigValue::number((string) $lot['slot_start']);
            $end = $start + max(1, min(100, (int) $lot['slot_count'])) - 1;
            $out .= '[' . self::lotName($id) . '] ; ' . ConfigValue::text((string) $lot['name']) . "\n";
            $out .= 'parkext => ' . ConfigValue::number((string) $lot['number']) . "\n";
            $out .= "parkext_exclusive = yes\n";
            $out .= "parkpos => {$start}-{$end}\n";
            $out .= "context => cenx-park-{$id}\n";
            $out .= "parkinghints = yes\n";
            $out .= 'parkingtime => ' . max(10, min(3600, (int) $lot['timeout_seconds'])) . "\n";
            $out .= "comebacktoorigin = no\n";
            $out .= "comebackcontext = cenx-park-timeout-{$id}\n";
            $out .= 'comebackdialtime = ' . $this->ringSeconds($lot) . "\n";
            $out .= "findslot => first\n";
            $out .= "courtesytone = beep\n";
            $out .= "parkedplay = caller\n";
            $music = $this->mohClass($lot['music_prompt_id'] ?? null);
            if ($music !== null) {
                $out .= "parkedmusicclass = {$music}\n";
            }
            $out .= "\n";
        }

        return $out;
    }

    /**
     * Zeilen in cenx-internal: Parkplätze einbinden (Parknummer, Positionen,
     * Hinweise für BLF) und Funktionscode zum Parken.
     */
    public function internalLines(): string
    {
        $out = '';
        foreach ($this->data->parkingLots as $lot) {
            $out .= 'include => cenx-park-' . (int) $lot['id'] . "\n";
        }
        $code = $this->features->code(FeatureCodes::PARK);
        $first = $this->data->parkingLots[0] ?? null;
        // Park() muss die erste Zeile sein, damit Asterisk ein blindes Weiterverbinden als Parken erkennt
        $out .= $first === null
            ? "exten => {$code},1,Answer()\n same => n,Playback(pbx-invalidpark)\n same => n,Hangup()\n"
            : "exten => {$code},1,Park(" . self::lotName((int) $first['id']) . ")\n same => n,Hangup()\n";

        return $out;
    }

    /**
     * Zeilen in cenx-local: Nummern der Konferenzräume.
     */
    public function localLines(): string
    {
        $out = '';
        foreach ($this->data->conferenceRooms as $room) {
            $number = ConfigValue::number((string) $room['number']);
            $out .= "exten => {$number},1,Goto(cenx-conf-" . (int) $room['id'] . ",s,1)\n";
        }

        return $out;
    }

    public function contexts(): string
    {
        $out = '';
        foreach ($this->data->parkingLots as $lot) {
            $out .= $this->timeoutContext($lot);
        }
        foreach ($this->data->conferenceRooms as $room) {
            $out .= $this->conferenceContext($room);
        }

        return $out;
    }

    /**
     * Nicht abgeholt: Asterisk springt mit dem Gerätenamen des Parkenden als
     * Nebenstelle hierher (z. B. PJSIP_200 oder PJSIP_200-web), unbekannte nach s.
     *
     * @param array<string, mixed> $lot
     */
    private function timeoutContext(array $lot): string
    {
        $id = (int) $lot['id'];
        $out = "[cenx-park-timeout-{$id}] ; " . ConfigValue::text((string) $lot['name']) . "\n";
        if ((int) $lot['return_to_parker'] === 1) {
            $ring = $this->ringSeconds($lot);
            foreach ($this->extensionsById as $ext) {
                $phone = 'PJSIP_' . ConfigGenerator::endpointName($ext);
                $web = 'PJSIP_' . ConfigGenerator::webEndpointName($ext);
                $out .= "exten => {$phone},1,NoOp(Zurueck an " . ConfigValue::number((string) $ext['number']) . ")\n";
                if ((int) ($ext['do_not_disturb'] ?? 0) !== 1) {
                    $out .= ' same => n,Dial(' . ConfigGenerator::dialTarget($ext) . ",{$ring},t)\n";
                }
                $out .= " same => n,Goto(s,1)\n";
                $out .= "exten => {$web},1,Goto({$phone},1)\n";
            }
        }
        $out .= "exten => s,1,NoOp(Geparkter Anruf auf \${PARKING_SPACE} nicht abgeholt)\n";
        $out .= FeatureGenerator::same($this->features->destination(Destination::fromRow($lot, 'fallback')));

        return $out . "\n";
    }

    // ------------------------------------------------------------ Konferenzen

    public function confbridgeConf(string $header): string
    {
        $out = $header . "\n";
        $out .= "[cenx-menu]\ntype=menu\n*=playback_and_continue(conf-usermenu)\n";
        $out .= self::menuKeys(['1' => 'toggle_mute', '4' => 'decrease_listening_volume',
            '6' => 'increase_listening_volume', '7' => 'decrease_talking_volume',
            '8' => 'leave_conference', '9' => 'increase_talking_volume']);
        $out .= "\n[cenx-moderator-menu]\ntype=menu\n*=playback_and_continue(conf-adminmenu)\n";
        $out .= self::menuKeys(['1' => 'toggle_mute', '2' => 'admin_toggle_conference_lock',
            '3' => 'admin_kick_last', '4' => 'decrease_listening_volume', '6' => 'increase_listening_volume',
            '7' => 'decrease_talking_volume', '8' => 'leave_conference', '9' => 'increase_talking_volume']);
        $out .= "\n";
        foreach ($this->data->conferenceRooms as $room) {
            $id = (int) $room['id'];
            $out .= "; Konferenzraum: " . ConfigValue::text((string) $room['name']) . "\n";
            $out .= "[cenx-bridge-{$id}]\ntype=bridge\n";
            $out .= 'max_members=' . max(2, min(200, (int) $room['max_members'])) . "\n";
            $out .= "mixing_interval=20\ninternal_sample_rate=auto\n\n";
            $common = 'announce_user_count=' . ((int) $room['announce_count'] === 1 ? 'yes' : 'no') . "\n"
                . 'music_on_hold_when_empty=' . ((int) $room['music_when_alone'] === 1 ? 'yes' : 'no') . "\n"
                . "announce_only_user=yes\ndsp_drop_silence=yes\n";
            $out .= "[cenx-user-{$id}]\ntype=user\n" . $common;
            if ((int) $room['wait_for_moderator'] === 1) {
                $out .= "wait_marked=yes\n";
            }
            if ((int) $room['end_with_moderator'] === 1) {
                $out .= "end_marked=yes\n";
            }
            $out .= "\n[cenx-moderator-{$id}]\ntype=user\nadmin=yes\nmarked=yes\n" . $common . "\n";
        }

        return $out;
    }

    /**
     * @param array<string, string> $keys
     */
    private static function menuKeys(array $keys): string
    {
        $out = '';
        foreach ($keys as $key => $action) {
            $out .= "{$key}={$action}\n*{$key}={$action}\n";
        }

        return $out;
    }

    /**
     * Moderatoren-Nebenstellen kommen ohne PIN als Moderator hinein. Sonst
     * Moderatoren-PIN = Moderator, Teilnehmer-PIN = Teilnehmer; ohne
     * Teilnehmer-PIN reicht # (oder Abwarten). Drei Versuche.
     *
     * @param array<string, mixed> $room
     */
    private function conferenceContext(array $room): string
    {
        $id = (int) $room['id'];
        $pin = self::pin((string) $room['pin']);
        $moderatorPin = self::pin((string) $room['moderator_pin']);
        $bridge = self::roomName($id) . ",cenx-bridge-{$id}";
        $out = "[cenx-conf-{$id}] ; " . ConfigValue::text((string) $room['name']) . "\n";
        $out .= "exten => s,1,Answer()\n same => n,Wait(1)\n";
        $moderators = [];
        foreach (array_map('intval', $room['members'] ?? []) as $extensionId) {
            if (isset($this->extensionsById[$extensionId])) {
                $moderators[] = ConfigValue::number((string) $this->extensionsById[$extensionId]['number']);
            }
        }
        if ($moderators !== []) {
            $test = implode(' | ', array_map(
                static fn (string $n): string => "\"\${CENX_EXTENSION}\" = \"{$n}\"",
                $moderators,
            ));
            $out .= " same => n,GotoIf(\$[{$test}]?moderator)\n";
        }
        if ($pin === '' && $moderatorPin === '') {
            $out .= " same => n,Goto(user)\n";
        } else {
            $out .= " same => n,Set(CENX_TRIES=0)\n";
            $out .= " same => n(pin),Read(CENX_PIN,conf-getpin,12,,1,10)\n";
            if ($moderatorPin !== '') {
                $out .= " same => n,GotoIf(\$[\"\${CENX_PIN}\" = \"{$moderatorPin}\"]?moderator)\n";
            }
            $out .= $pin === ''
                ? " same => n,Goto(user)\n"
                : " same => n,GotoIf(\$[\"\${CENX_PIN}\" = \"{$pin}\"]?user)\n";
            $out .= " same => n,Playback(conf-invalidpin)\n";
            $out .= " same => n,Set(CENX_TRIES=\$[\${CENX_TRIES} + 1])\n";
            $out .= " same => n,GotoIf(\$[\${CENX_TRIES} < 3]?pin)\n";
            $out .= " same => n,Hangup()\n";
        }
        $out .= " same => n(user),ConfBridge({$bridge},cenx-user-{$id},cenx-menu)\n same => n,Hangup()\n";
        $out .= " same => n(moderator),ConfBridge({$bridge},cenx-moderator-{$id},cenx-moderator-menu)\n";
        $out .= " same => n,Hangup()\n";
        // Vom Moderator im Webclient eingeladen: ohne PIN als Teilnehmer
        $out .= "exten => invited,1,Answer()\n";
        $out .= " same => n,ConfBridge({$bridge},cenx-user-{$id},cenx-menu)\n same => n,Hangup()\n";

        return $out . "\n";
    }

    private static function pin(string $pin): string
    {
        if ($pin !== '' && !preg_match('/^[0-9]{1,12}$/', $pin)) {
            throw new \InvalidArgumentException('Ungültige PIN');
        }

        return $pin;
    }

    /**
     * @param array<string, mixed> $lot
     */
    private function ringSeconds(array $lot): int
    {
        return max(5, min(120, (int) ($lot['return_ring_seconds'] ?? 30)));
    }

    private function mohClass(mixed $promptId): ?string
    {
        if ($promptId === null || $promptId === '') {
            return null;
        }
        $prompt = $this->data->prompts[(int) $promptId] ?? null;

        return $prompt !== null && $prompt['kind'] === 'moh' ? 'cenx-moh-' . (int) $promptId : null;
    }
}
