<?php

declare(strict_types=1);

namespace Tx9\Asterisk;

use Tx9\Mesh\MeshService;
use Tx9\Mesh\MeshSettings;
use Tx9\Telephony\ExtensionNumber;

/**
 * Asterisk-Konfiguration für den Knotenverbund (Lastenheft M-KNO).
 *
 * Wählplan: Nummern, die hier keiner kennt, sucht tx9-mesh in der AstDB
 * (Familie tx9route) mit dem längsten passenden Präfix. Der Eintrag nennt den
 * PJSIP-Endpunkt des nächsten Knotens, "down" (Knoten bekannt, aber nicht
 * erreichbar: Ansage statt Klingeln ins Leere) oder "local:<Endpunkt>" (Gast
 * auf diesem Knoten). Der Dienst `bin/tx9 mesh:run` pflegt die Einträge,
 * deshalb braucht ein Ausfall oder eine Rückkehr kein Neuladen.
 *
 * Schleifenschutz zusätzlich zum Pfadvektor: Jeder Knoten zählt im Kopf
 * X-TX9-Hops mit und bricht nach RouteTable::MAX_HOPS Sprüngen ab. Solange
 * im Verbund noch Knoten mit älterem Stand (vor der Umbenennung) laufen, geht
 * der Zähler zusätzlich als X-CENX-Hops mit und wird von dort gelesen, wenn
 * X-TX9-Hops fehlt.
 *
 * PJSIP: je bekanntem Knoten ein Endpunkt tx9-node-<kennung> (Anmeldung mit
 * dem aus dem Verbundschlüssel abgeleiteten Passwort, Erkennung über die
 * Adresse, qualify als zweite Ausfallerkennung) und je Ausweich-Konto ein
 * Gast-Endpunkt mit dem Namen und Passwort des Geräts auf seinem Knoten.
 */
final class MeshGenerator
{
    public const MAX_HOPS = 8;

    public function __construct(
        private readonly PbxData $data,
        private readonly FeatureGenerator $features,
        private readonly string $outboundPrefix,
        /** Endpunkte der eigenen Nebenstellen (Gäste dürfen nicht gleich heißen) */
        private readonly array $localEndpoints = [],
    ) {
    }

    public function enabled(): bool
    {
        return $this->data->mesh !== null && $this->data->mesh->enabled;
    }

    private function settings(): MeshSettings
    {
        assert($this->data->mesh !== null);

        return $this->data->mesh;
    }

    /**
     * Am Ende von tx9-internal: unbekannte Nummern über den Verbund.
     */
    public function internalLines(): string
    {
        return $this->enabled() ? "include => tx9-mesh-out\n" : '';
    }

    /**
     * @param callable(string, array<string, string>, list<string>=): string $section
     */
    public function pjsip(callable $section): string
    {
        if (!$this->enabled()) {
            return '';
        }
        $settings = $this->settings();
        $secret = ConfigValue::secret($settings->sipSecret());
        $out = '';
        foreach ($this->data->meshNodes as $node) {
            $id = (string) $node['node_id'];
            if ($id === $settings->nodeId || !MeshSettings::validNodeId($id) || (string) $node['sip_host'] === '') {
                continue;
            }
            $name = MeshService::endpoint($id);
            $host = ConfigValue::host((string) $node['sip_host']);
            $port = max(1, min(65535, (int) $node['sip_port']));
            $transport = in_array($node['sip_transport'], ['udp', 'tcp', 'tls'], true)
                ? (string) $node['sip_transport'] : 'udp';
            $out .= '; Knoten: ' . ConfigValue::text((string) $node['name']) . " ({$id})\n";
            $out .= $section($name, [
                'type' => 'endpoint',
                'transport' => 'tx9-' . $transport,
                'context' => 'tx9-from-node',
                'disallow' => 'all',
                'allow' => 'g722,alaw,ulaw',
                'aors' => $name,
                'auth' => 'tx9-mesh-auth',
                'outbound_auth' => 'tx9-mesh-auth',
                'direct_media' => 'no',
                'rtp_symmetric' => 'yes',
                'force_rport' => 'yes',
                'rewrite_contact' => 'yes',
                'dtmf_mode' => 'rfc4733',
                'send_pai' => 'yes',
                'trust_id_inbound' => 'yes',
                'trust_id_outbound' => 'yes',
            ]);
            $out .= $section($name, [
                'type' => 'aor',
                'contact' => "sip:{$host}:{$port}" . ($transport === 'udp' ? '' : ";transport={$transport}"),
                'qualify_frequency' => '15',
            ]);
            $out .= $section($name . '-identify', ['type' => 'identify', 'endpoint' => $name, 'match' => $host]);
        }
        if ($out !== '') {
            $out = $section('tx9-mesh-auth', [
                'type' => 'auth',
                'auth_type' => 'userpass',
                'username' => 'tx9-mesh',
                'password' => $secret,
            ]) . $out;
        }
        $local = array_flip($this->localEndpoints);
        foreach ($this->data->meshGuests as $guest) {
            $name = (string) $guest['endpoint'];
            $base = (string) preg_replace('/-m\d+$/', '', $name);
            if (isset($local[$base]) || isset($local[$name]) || !preg_match('/^[A-Za-z0-9_.+-]{1,64}$/', $name)) {
                continue;
            }
            $number = ConfigValue::number((string) $guest['number']);
            $display = str_replace('"', '', ConfigValue::text((string) $guest['display_name']));
            $endpoint = [
                'type' => 'endpoint',
                'context' => 'tx9-from-guest',
                'disallow' => 'all',
                // G.729 zuletzt: Smartphones, die beim Heimatknoten nur G.729 sprechen, kommen auch hier durch
                'allow' => 'g722,alaw,ulaw,opus,g729',
                'auth' => $name . '-auth',
                'aors' => $name,
                'callerid' => "\"{$display}\" <{$number}>",
                'direct_media' => 'no',
                'rtp_symmetric' => 'yes',
                'force_rport' => 'yes',
                'rewrite_contact' => 'yes',
                'dtmf_mode' => 'rfc4733',
            ];
            if ((int) $guest['srtp'] === 1) {
                // Gerät verlangt SRTP (über TLS); unverschlüsselte Gegenstellen bleiben möglich
                $endpoint['media_encryption'] = 'sdes';
                $endpoint['media_encryption_optimistic'] = 'yes';
            }
            $out .= '; Gast von Knoten ' . ConfigValue::text((string) $guest['origin']) . "\n";
            $out .= $section($name, $endpoint, ['TX9_GUEST=' . $number]);
            $out .= $section($name . '-auth', [
                'type' => 'auth',
                'auth_type' => 'userpass',
                'username' => $name,
                'password' => ConfigValue::secret((string) $guest['secret']),
            ]);
            $out .= $section($name, [
                'type' => 'aor',
                'max_contacts' => '1',
                'remove_existing' => 'yes',
                'qualify_frequency' => '30',
                // Kurze Anmeldedauer: Kommt der eigene Knoten zurück, ist der Gast schnell wieder weg
                'maximum_expiration' => '300',
                'default_expiration' => '120',
            ]);
        }

        return $out === '' ? '' : "\n; --- Knotenverbund\n" . $out;
    }

    public function contexts(): string
    {
        if (!$this->enabled()) {
            return '';
        }
        $max = self::MAX_HOPS;
        $prompt = $this->features->soundPath($this->settings()->unreachablePrompt)
            ?? 'all-circuits-busy-now&please-try-call-later';
        $family = MeshService::ASTDB_FAMILY;

        $out = "[tx9-mesh-out]\n";
        $out .= "exten => _X.,1,Set(TX9_MESH_HOPS=0)\n same => n,Goto(tx9-mesh,\${EXTEN},1)\n\n";

        // Von einem anderen Knoten: zuerst die eigenen Nummern, dann weiter durch den Verbund
        $out .= "[tx9-from-node]\ninclude => tx9-local\ninclude => tx9-mesh-transit\n";
        $out .= "exten => i,1,Congestion(3)\n\n";
        $out .= "[tx9-mesh-transit]\n";
        $out .= "exten => _X.,1,Set(TX9_MESH_HOPS=\${PJSIP_HEADER(read,X-TX9-Hops)})\n";
        $out .= " same => n,ExecIf(\$[\"\${TX9_MESH_HOPS}\" = \"\"]"
            . "?Set(TX9_MESH_HOPS=\${PJSIP_HEADER(read,X-CENX-Hops)}))\n";
        $out .= " same => n,Set(TX9_MESH_HOPS=\$[0\${FILTER(0123456789,\${TX9_MESH_HOPS})} + 0])\n";
        $out .= " same => n,Goto(tx9-mesh,\${EXTEN},1)\n\n";

        $out .= "[tx9-mesh]\n";
        $out .= "exten => _X.,1,GotoIf(\$[\${TX9_MESH_HOPS} >= {$max}]?loop)\n";
        $out .= " same => n,Set(TX9_L=\${LEN(\${EXTEN})})\n";
        // Längster passender Eintrag: ganze Nummer (Gast), dann immer kürzere Präfixe
        $out .= " same => n(next),GotoIf(\$[\${TX9_L} < 1]?unknown)\n";
        $out .= " same => n,GotoIf(\${DB_EXISTS({$family}/\${EXTEN:0:\${TX9_L}})}?found)\n";
        $out .= " same => n,Set(TX9_L=\$[\${TX9_L} - 1])\n";
        $out .= " same => n,Goto(next)\n";
        $out .= " same => n(found),Set(TX9_ROUTE=\${DB_RESULT})\n";
        $out .= " same => n,GotoIf(\$[\"\${TX9_ROUTE}\" = \"down\"]?down)\n";
        $out .= " same => n,GotoIf(\$[\"\${TX9_ROUTE:0:6}\" = \"local:\"]?local)\n";
        // Zweite Ausfallerkennung: qualify meldet den Nachbarn als nicht verfügbar
        $out .= " same => n,GotoIf(\$[\"\${DEVICE_STATE(PJSIP/\${TX9_ROUTE})}\" = \"UNAVAILABLE\"]?down)\n";
        $out .= " same => n,Dial(PJSIP/\${EXTEN}@\${TX9_ROUTE},,Tb(tx9-mesh-hdr^s^1(\$[\${TX9_MESH_HOPS} + 1])))\n";
        // Antwortet der Knoten nicht, Ansage; lehnt er ab (Teilnehmer besetzt, nicht angemeldet), dessen Grund
        $out .= " same => n,GotoIf(\$[\"\${DIALSTATUS}\" = \"CHANUNAVAIL\" & \"\${HANGUPCAUSE}\" = \"0\"]?down)\n";
        $out .= " same => n,GotoIf(\$[\"\${DEVICE_STATE(PJSIP/\${TX9_ROUTE})}\" = \"UNAVAILABLE\"]?down)\n";
        $out .= " same => n,Hangup(\${HANGUPCAUSE})\n";
        $out .= " same => n(local),Dial(PJSIP/\${TX9_ROUTE:6},,T)\n";
        $out .= " same => n,Hangup()\n";
        $out .= " same => n(down),NoOp(Knoten fuer \${EXTEN} nicht erreichbar)\n";
        $out .= " same => n,Progress()\n";
        $out .= " same => n,Playback({$prompt},noanswer)\n";
        // Ursache 20 (Teilnehmer abwesend) = SIP 480 Temporarily Unavailable
        $out .= " same => n,Hangup(20)\n";
        $out .= " same => n(loop),NoOp(Zu viele Spruenge zwischen Knoten: \${EXTEN})\n";
        $out .= " same => n,Congestion(3)\n";
        $out .= " same => n(unknown),Congestion(3)\n\n";

        $out .= "[tx9-mesh-hdr]\n";
        $out .= "exten => s,1,Set(PJSIP_HEADER(add,X-TX9-Hops)=\${ARG1})\n";
        $out .= " same => n,Set(PJSIP_HEADER(add,X-CENX-Hops)=\${ARG1}) ; Knoten mit aelterem Stand\n";
        $out .= " same => n,Return()\n\n";

        // Gäste (Geräte eines ausgefallenen Knotens): intern, Verbund und Notruf über die Trunks hier
        $out .= "[tx9-from-guest]\n";
        foreach (ExtensionNumber::EMERGENCY_NUMBERS as $emergency) {
            $out .= "exten => {$emergency},1,Goto(tx9-emergency,{$emergency},1)\n";
            $out .= "exten => {$this->outboundPrefix}{$emergency},1,Goto(tx9-emergency,{$emergency},1)\n";
        }
        $out .= "include => tx9-local\ninclude => tx9-mesh-out\n";
        $out .= "exten => i,1,Congestion(3)\n\n";

        return $out;
    }
}
