<?php

declare(strict_types=1);

namespace Cenx\Asterisk;

use Cenx\Mesh\MeshService;
use Cenx\Mesh\MeshSettings;
use Cenx\Telephony\ExtensionNumber;

/**
 * Asterisk-Konfiguration für den Knotenverbund (Lastenheft M-KNO).
 *
 * Wählplan: Nummern, die hier keiner kennt, sucht cenx-mesh in der AstDB
 * (Familie cenxroute) mit dem längsten passenden Präfix. Der Eintrag nennt den
 * PJSIP-Endpunkt des nächsten Knotens, "down" (Knoten bekannt, aber nicht
 * erreichbar: Ansage statt Klingeln ins Leere) oder "local:<Endpunkt>" (Gast
 * auf diesem Knoten). Der Dienst `bin/cenx mesh:run` pflegt die Einträge,
 * deshalb braucht ein Ausfall oder eine Rückkehr kein Neuladen.
 *
 * Schleifenschutz zusätzlich zum Pfadvektor: Jeder Knoten zählt im Kopf
 * X-CENX-Hops mit und bricht nach RouteTable::MAX_HOPS Sprüngen ab.
 *
 * PJSIP: je bekanntem Knoten ein Endpunkt cenx-node-<kennung> (Anmeldung mit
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
     * Am Ende von cenx-internal: unbekannte Nummern über den Verbund.
     */
    public function internalLines(): string
    {
        return $this->enabled() ? "include => cenx-mesh-out\n" : '';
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
                'transport' => 'cenx-' . $transport,
                'context' => 'cenx-from-node',
                'disallow' => 'all',
                'allow' => 'g722,alaw,ulaw',
                'aors' => $name,
                'auth' => 'cenx-mesh-auth',
                'outbound_auth' => 'cenx-mesh-auth',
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
            $out = $section('cenx-mesh-auth', [
                'type' => 'auth',
                'auth_type' => 'userpass',
                'username' => 'cenx-mesh',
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
                'context' => 'cenx-from-guest',
                'disallow' => 'all',
                'allow' => 'g722,alaw,ulaw,opus',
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
            $out .= $section($name, $endpoint, ['CENX_GUEST=' . $number]);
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

        $out = "[cenx-mesh-out]\n";
        $out .= "exten => _X.,1,Set(CENX_MESH_HOPS=0)\n same => n,Goto(cenx-mesh,\${EXTEN},1)\n\n";

        // Von einem anderen Knoten: zuerst die eigenen Nummern, dann weiter durch den Verbund
        $out .= "[cenx-from-node]\ninclude => cenx-local\ninclude => cenx-mesh-transit\n";
        $out .= "exten => i,1,Congestion(3)\n\n";
        $out .= "[cenx-mesh-transit]\n";
        $out .= "exten => _X.,1,Set(CENX_MESH_HOPS=\$[0\${FILTER(0123456789,"
            . "\${PJSIP_HEADER(read,X-CENX-Hops)})} + 0])\n";
        $out .= " same => n,Goto(cenx-mesh,\${EXTEN},1)\n\n";

        $out .= "[cenx-mesh]\n";
        $out .= "exten => _X.,1,GotoIf(\$[\${CENX_MESH_HOPS} >= {$max}]?loop)\n";
        $out .= " same => n,Set(CENX_L=\${LEN(\${EXTEN})})\n";
        // Längster passender Eintrag: ganze Nummer (Gast), dann immer kürzere Präfixe
        $out .= " same => n(next),GotoIf(\$[\${CENX_L} < 1]?unknown)\n";
        $out .= " same => n,GotoIf(\${DB_EXISTS({$family}/\${EXTEN:0:\${CENX_L}})}?found)\n";
        $out .= " same => n,Set(CENX_L=\$[\${CENX_L} - 1])\n";
        $out .= " same => n,Goto(next)\n";
        $out .= " same => n(found),Set(CENX_ROUTE=\${DB_RESULT})\n";
        $out .= " same => n,GotoIf(\$[\"\${CENX_ROUTE}\" = \"down\"]?down)\n";
        $out .= " same => n,GotoIf(\$[\"\${CENX_ROUTE:0:6}\" = \"local:\"]?local)\n";
        // Zweite Ausfallerkennung: qualify meldet den Nachbarn als nicht verfügbar
        $out .= " same => n,GotoIf(\$[\"\${DEVICE_STATE(PJSIP/\${CENX_ROUTE})}\" = \"UNAVAILABLE\"]?down)\n";
        $out .= " same => n,Dial(PJSIP/\${EXTEN}@\${CENX_ROUTE},,Tb(cenx-mesh-hdr^s^1(\$[\${CENX_MESH_HOPS} + 1])))\n";
        // Antwortet der Knoten nicht, Ansage; lehnt er ab (Teilnehmer besetzt, nicht angemeldet), dessen Grund
        $out .= " same => n,GotoIf(\$[\"\${DIALSTATUS}\" = \"CHANUNAVAIL\" & \"\${HANGUPCAUSE}\" = \"0\"]?down)\n";
        $out .= " same => n,GotoIf(\$[\"\${DEVICE_STATE(PJSIP/\${CENX_ROUTE})}\" = \"UNAVAILABLE\"]?down)\n";
        $out .= " same => n,Hangup(\${HANGUPCAUSE})\n";
        $out .= " same => n(local),Dial(PJSIP/\${CENX_ROUTE:6},,T)\n";
        $out .= " same => n,Hangup()\n";
        $out .= " same => n(down),NoOp(Knoten fuer \${EXTEN} nicht erreichbar)\n";
        $out .= " same => n,Progress()\n";
        $out .= " same => n,Playback({$prompt},noanswer)\n";
        // Ursache 20 (Teilnehmer abwesend) = SIP 480 Temporarily Unavailable
        $out .= " same => n,Hangup(20)\n";
        $out .= " same => n(loop),NoOp(Zu viele Spruenge zwischen Knoten: \${EXTEN})\n";
        $out .= " same => n,Congestion(3)\n";
        $out .= " same => n(unknown),Congestion(3)\n\n";

        $out .= "[cenx-mesh-hdr]\n";
        $out .= "exten => s,1,Set(PJSIP_HEADER(add,X-CENX-Hops)=\${ARG1})\n same => n,Return()\n\n";

        // Gäste (Geräte eines ausgefallenen Knotens): intern, Verbund und Notruf über die Trunks hier
        $out .= "[cenx-from-guest]\n";
        foreach (ExtensionNumber::EMERGENCY_NUMBERS as $emergency) {
            $out .= "exten => {$emergency},1,Goto(cenx-emergency,{$emergency},1)\n";
            $out .= "exten => {$this->outboundPrefix}{$emergency},1,Goto(cenx-emergency,{$emergency},1)\n";
        }
        $out .= "include => cenx-local\ninclude => cenx-mesh-out\n";
        $out .= "exten => i,1,Congestion(3)\n\n";

        return $out;
    }
}
