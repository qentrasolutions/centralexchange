<?php

declare(strict_types=1);

namespace Cenx\Network\Firewall;

/**
 * Bewertet die gesammelten Rohdaten Port für Port.
 *
 * Grundsatz: „in Ordnung“ gibt es nur, wenn etwas wirklich geprüft wurde.
 * Was sich vom Server aus nicht von außen prüfen lässt, steht als „nicht
 * geprüft“ da, nie als Erfolg.
 */
final class Evaluator
{
    /**
     * @return list<CheckResult>
     */
    public static function evaluate(Facts $f): array
    {
        return [
            self::publicIp($f),
            self::nat($f),
            self::natMapping($f),
            self::dns($f),
            self::probe($f),
            self::http($f),
            self::https($f),
            self::websocket($f),
            self::sipUdp($f),
            self::sipTcp($f),
            self::sipTls($f),
            self::rtp($f),
            self::sipAlg($f),
        ];
    }

    /**
     * Gesamtergebnis: schlechtester Einzelwert. Nur „in Ordnung“, wenn nichts übersprungen wurde.
     *
     * @param list<CheckResult> $results
     */
    public static function overall(array $results): CheckStatus
    {
        $statuses = array_map(static fn (CheckResult $r): CheckStatus => $r->status, $results);
        foreach ([CheckStatus::Error, CheckStatus::Warning, CheckStatus::Skipped] as $status) {
            if (in_array($status, $statuses, true)) {
                return $status;
            }
        }

        return CheckStatus::Ok;
    }

    private static function publicIp(Facts $f): CheckResult
    {
        $label = t('Öffentliche IP-Adresse (STUN)');
        $ips = [];
        foreach ($f->stun as $answer) {
            if (isset($answer['ip'])) {
                $ips[$answer['ip']] = true;
            }
        }
        if ($ips === []) {
            $detail = t('Keiner der STUN-Server hat geantwortet.');

            return new CheckResult('public_ip', $label, CheckStatus::Error, $detail, t(
                'Ausgehendes UDP ist blockiert oder die Namensauflösung funktioniert nicht. Ohne ausgehendes UDP '
                . 'erreicht Asterisk weder SIP-Provider noch Telefone unterwegs.',
            ));
        }
        if (count($ips) > 1) {
            return new CheckResult('public_ip', $label, CheckStatus::Warning, implode(', ', array_keys($ips)), t(
                'Die STUN-Server sehen verschiedene Adressen. Möglicherweise gibt es mehrere Internetanschlüsse '
                . 'oder Lastverteilung. SIP braucht eine feste ausgehende Adresse.',
            ));
        }

        return new CheckResult('public_ip', $label, CheckStatus::Ok, (string) $f->publicIp());
    }

    private static function nat(Facts $f): CheckResult
    {
        $label = t('NAT und öffentliche Adresse in CENX');
        $public = $f->publicIp();
        if ($public === null) {
            $detail = t('Ohne Antwort eines STUN-Servers nicht feststellbar.');

            return new CheckResult('nat', $label, CheckStatus::Skipped, $detail);
        }
        $configured = $f->configuredExternal;
        if ($f->configuredExternalIps !== [] && $f->configuredExternalIps !== [$f->configuredExternal]) {
            $configured .= ' (' . implode(', ', $f->configuredExternalIps) . ')';
        }

        if ($f->localIp === $public) {
            if ($f->configuredExternal !== '' && !in_array($public, $f->configuredExternalIps, true)) {
                return new CheckResult('nat', $label, CheckStatus::Warning, t(
                    'Keine NAT: Der Server hat selbst die öffentliche Adresse {ip}.',
                    ['ip' => $public],
                ), t(
                    'Eingetragen ist aber {configured}. Das Feld unter Einstellungen > Netzwerk leeren '
                    . 'oder korrigieren.',
                    ['configured' => $configured],
                ));
            }

            return new CheckResult('nat', $label, CheckStatus::Ok, t(
                'Keine NAT: Der Server hat selbst die öffentliche Adresse {ip}.',
                ['ip' => $public],
            ));
        }

        $detail = t('Intern {local}, öffentlich {public}', ['local' => $f->localIp ?? '?', 'public' => $public]);
        if ($f->configuredExternal === '') {
            return new CheckResult('nat', $label, CheckStatus::Error, $detail, t(
                'Der Server steht hinter NAT, aber in CENX ist keine öffentliche Adresse eingetragen. Unter '
                . 'Einstellungen > Netzwerk {ip} eintragen, sonst hören externe Telefone und Provider einander nicht.',
                ['ip' => $public],
            ));
        }
        if (!in_array($public, $f->configuredExternalIps, true)) {
            return new CheckResult('nat', $label, CheckStatus::Error, $detail, t(
                'Eingetragen ist {configured}, tatsächlich ist der Server unter {ip} zu sehen. Adresse korrigieren; '
                . 'bei wechselnder IP-Adresse einen DynDNS-Namen eintragen.',
                ['configured' => $configured, 'ip' => $public],
            ));
        }
        if ($f->localIp !== null && !self::inNets($f->localIp, $f->localNets)) {
            return new CheckResult('nat', $label, CheckStatus::Warning, $detail, t(
                'Das interne Netz des Servers fehlt unter „Lokale Netze“ (Einstellungen > Netzwerk). Telefone im '
                . 'eigenen Netz bekommen sonst die öffentliche Adresse genannt. Z. B. {net} eintragen.',
                ['net' => self::suggestNet($f->localIp)],
            ));
        }

        return new CheckResult('nat', $label, CheckStatus::Ok, $detail . ' – ' . t('in CENX richtig eingetragen'));
    }

    private static function natMapping(Facts $f): CheckResult
    {
        $label = t('NAT-Verhalten des Routers');
        $answers = array_values(array_filter($f->stun, static fn (array $a): bool => isset($a['ip'], $a['port'])));
        if ($f->publicIp() !== null && $f->localIp === $f->publicIp()) {
            return new CheckResult('nat_mapping', $label, CheckStatus::Ok, t('Keine NAT.'));
        }
        if (count($answers) < 2) {
            return new CheckResult('nat_mapping', $label, CheckStatus::Skipped, t(
                'Dafür müssen mindestens zwei STUN-Server antworten.',
            ));
        }
        $ports = array_unique(array_map(static fn (array $a): int => (int) $a['port'], $answers));
        if (count($ports) === 1) {
            return new CheckResult('nat_mapping', $label, CheckStatus::Ok, t(
                'Der Router behält die Zuordnung bei (Port {port} für alle Ziele).',
                ['port' => $answers[0]['port']],
            ));
        }

        return new CheckResult('nat_mapping', $label, CheckStatus::Warning, t(
            'Symmetrisches NAT: je Ziel ein anderer Port ({ports}).',
            ['ports' => implode(', ', $ports)],
        ), t(
            'Ohne Portweiterleitungen für SIP und RTP kommt Sprache von außen dann oft nicht an. Die '
            . 'Weiterleitungen unten unbedingt einrichten.',
        ));
    }

    private static function dns(Facts $f): CheckResult
    {
        $label = t('Domainname (Let\'s Encrypt, WebRTC)');
        if ($f->fqdn === '') {
            return new CheckResult('dns', $label, CheckStatus::Warning, t(
                'Kein Domainname eingetragen (Einstellungen > Zertifikat).',
            ), t(
                'Ohne Domainname gibt es kein Let\'s-Encrypt-Zertifikat, und Browser lehnen WebRTC mit dem '
                . 'selbst signierten Zertifikat oft ab.',
            ));
        }
        if ($f->fqdnIps === []) {
            return new CheckResult('dns', $label, CheckStatus::Error, t('{fqdn} lässt sich nicht auflösen.', [
                'fqdn' => $f->fqdn,
            ]), t('Beim DNS-Anbieter einen A-Eintrag auf die öffentliche Adresse anlegen.'));
        }
        $public = $f->publicIp();
        $detail = $f->fqdn . ' → ' . implode(', ', $f->fqdnIps);
        if ($public !== null && !in_array($public, $f->fqdnIps, true)) {
            return new CheckResult('dns', $label, CheckStatus::Error, $detail, t(
                'Der Name zeigt nicht auf die öffentliche Adresse {ip} dieses Servers. Let\'s Encrypt und Telefone '
                . 'landen sonst woanders. A-Eintrag korrigieren.',
                ['ip' => $public],
            ));
        }

        return new CheckResult('dns', $label, $public === null ? CheckStatus::Warning : CheckStatus::Ok, $detail);
    }

    private static function probe(Facts $f): CheckResult
    {
        $label = t('Gegenstelle für die Prüfung von außen');
        if (!$f->probeConfigured) {
            return new CheckResult('probe', $label, CheckStatus::Skipped, t('Keine Gegenstelle eingerichtet.'), t(
                'Ob Ports von außen erreichbar sind, lässt sich nur von außen prüfen. Dafür das Prüfskript '
                . 'auf einem Rechner außerhalb des eigenen Netzes starten und unten eintragen.',
            ));
        }
        if ($f->probeError !== null) {
            $hint = $f->publicIp() === null && $f->configuredExternalIps === []
                ? t('Erst die öffentliche Adresse klären, siehe oben.')
                : t('Läuft das Prüfskript, ist der Port der Gegenstelle erreichbar und stimmt der Schlüssel?');

            return new CheckResult('probe', $label, CheckStatus::Error, $f->probeError, $hint);
        }
        $detail = t('Prüfte {target} von außen', ['target' => (string) $f->probeTarget]);
        $public = $f->publicIp();
        if ($public !== null && $f->probeSeenIp !== null && $f->probeSeenIp !== $public) {
            return new CheckResult('probe', $label, CheckStatus::Warning, $detail, t(
                'Die Gegenstelle sah CENX unter {seen}, STUN unter {public}. Gibt es mehrere Internetanschlüsse?',
                ['seen' => $f->probeSeenIp, 'public' => $public],
            ));
        }

        return new CheckResult('probe', $label, CheckStatus::Ok, $detail);
    }

    private static function http(Facts $f): CheckResult
    {
        $label = t('80/TCP – HTTP (Let\'s Encrypt)');
        $r = self::probeResult($f, 'http');
        if (!$r instanceof ProbeResultView) {
            return self::notChecked('http', $label);
        }
        if (!$r->reachable) {
            return new CheckResult('http', $label, CheckStatus::Error, self::noConnection($r), self::forwardHint(
                $f,
                'http',
                '80/TCP',
                t('Let\'s Encrypt kann das Zertifikat sonst nicht ausstellen oder verlängern. Manche Provider '
                    . 'sperren Port 80; dann beim Provider freischalten lassen.'),
            ));
        }
        $status = t('HTTP {status}', ['status' => $r->status ?? '?']);
        if ($f->marker === null) {
            $detail = t('Antwortet ({status}).', ['status' => $status]);

            return new CheckResult('http', $label, CheckStatus::Warning, $detail, t(
                'Ob die Antwort von diesem Server kommt, lässt sich nicht bestätigen: Die Kennung unter '
                . '/.well-known/acme-challenge/cenx-id fehlt. install.sh erneut ausführen.',
            ));
        }
        if (trim($r->body) !== $f->marker) {
            return new CheckResult('http', $label, CheckStatus::Error, t(
                'Antwortet ({status}), aber nicht dieser Server.',
                ['status' => $status],
            ), t(
                'Port 80 führt zu einem anderen Gerät, z. B. zur Weboberfläche des Routers. Weiterleitung 80/TCP '
                . 'auf {ip} richten und die Fernwartung des Routers auf Port 80 abschalten.',
                ['ip' => $f->localIp ?? '?'],
            ));
        }

        $detail = t('Von außen erreichbar, es antwortet dieser Server.');

        return new CheckResult('http', $label, CheckStatus::Ok, $detail);
    }

    private static function https(Facts $f): CheckResult
    {
        $label = t('443/TCP – HTTPS (Webinterface, Webclient)');

        $why = t('Webinterface, Webclient und Telefonbuch sind von außen sonst nicht erreichbar.');

        return self::tls($f, 'https', $label, 'https', '443/TCP', $why);
    }

    private static function websocket(Facts $f): CheckResult
    {
        $label = t('WebSocket /ws über 443 (WebRTC)');
        $r = self::probeResult($f, 'websocket');
        if (!$r instanceof ProbeResultView) {
            return self::notChecked('websocket', $label);
        }
        if (!$r->reachable || !$r->tls) {
            return new CheckResult('websocket', $label, CheckStatus::Error, t('Hängt an Port 443, siehe oben.'));
        }
        if ($r->status === 101) {
            return new CheckResult('websocket', $label, CheckStatus::Ok, t('Verbindungsaufbau für WebRTC klappt.'));
        }

        return new CheckResult('websocket', $label, CheckStatus::Error, t('Antwort HTTP {status} statt 101.', [
            'status' => $r->status ?? '?',
        ]), t(
            'Apache leitet /ws an Asterisk (127.0.0.1:8088) weiter. Läuft Asterisk und ist dessen HTTP-Server '
            . 'aktiv? Ein vorgeschalteter Proxy muss WebSocket durchlassen.',
        ));
    }

    private static function sipUdp(Facts $f): CheckResult
    {
        $label = t('{port}/UDP – SIP', ['port' => $f->sipPort]);
        $r = self::probeResult($f, 'sip-udp');
        if (!$r instanceof ProbeResultView) {
            return self::notChecked('sip_udp', $label);
        }
        if ($r->response !== '') {
            return new CheckResult('sip_udp', $label, CheckStatus::Ok, t('Asterisk antwortet: {response}', [
                'response' => $r->response,
            ]));
        }

        return self::sipFailure($f, 'sip_udp', $label, 'sip-udp', $f->sipPort . '/UDP', t('Keine Antwort von außen.'));
    }

    private static function sipTcp(Facts $f): CheckResult
    {
        $label = t('{port}/TCP – SIP', ['port' => $f->sipPort]);
        $r = self::probeResult($f, 'sip-tcp');
        if (!$r instanceof ProbeResultView) {
            return self::notChecked('sip_tcp', $label);
        }
        if ($r->response !== '') {
            return new CheckResult('sip_tcp', $label, CheckStatus::Ok, t('Asterisk antwortet: {response}', [
                'response' => $r->response,
            ]));
        }
        if ($r->reachable) {
            return new CheckResult('sip_tcp', $label, CheckStatus::Warning, t(
                'Verbindung steht, aber keine SIP-Antwort.',
            ), t('Möglicherweise beantwortet ein anderes Gerät oder ein SIP-ALG im Router den Port.'));
        }

        return self::sipFailure($f, 'sip_tcp', $label, 'sip-tcp', $f->sipPort . '/TCP', self::noConnection($r));
    }

    private static function sipTls(Facts $f): CheckResult
    {
        $label = t('{port}/TCP – SIP über TLS', ['port' => $f->sipTlsPort]);
        $why = t('Telefone mit verschlüsseltem SIP erreichen die Anlage von außen sonst nicht.');
        $result = self::tls($f, 'sip-tls', $label, 'sip-tls', $f->sipTlsPort . '/TCP', $why);
        if ($result->status === CheckStatus::Error && $f->sipNets !== []) {
            return self::restricted($f, 'sip_tls', $label, $result->detail);
        }

        return new CheckResult('sip_tls', $label, $result->status, $result->detail, $result->hint);
    }

    private static function rtp(Facts $f): CheckResult
    {
        $label = t('{start}–{end}/UDP – Sprache (RTP)', ['start' => $f->rtpStart, 'end' => $f->rtpEnd]);
        if (self::probeResult($f, 'rtp') === null) {
            return self::notChecked('rtp', $label);
        }
        if ($f->rtpTested === []) {
            return new CheckResult('rtp', $label, CheckStatus::Skipped, t(
                'Im RTP-Bereich war kein Port frei, um Testpakete zu empfangen.',
            ));
        }
        $got = array_values(array_intersect($f->rtpTested, $f->rtpReceived));
        $missing = array_values(array_diff($f->rtpTested, $f->rtpReceived));
        $detail = t('{got} von {count} Stichproben-Ports kamen an.', [
            'got' => count($got),
            'count' => count($f->rtpTested),
        ]);
        if ($missing === []) {
            return new CheckResult('rtp', $label, CheckStatus::Ok, $detail);
        }
        $forward = t('Im Router Portweiterleitung {start}–{end}/UDP auf {ip} einrichten.', [
            'start' => $f->rtpStart,
            'end' => $f->rtpEnd,
            'ip' => $f->localIp ?? '?',
        ]);
        if ($got === []) {
            return new CheckResult('rtp', $label, CheckStatus::Error, $detail, $forward . ' ' . t(
                'Sonst hören Gesprächspartner von außen oft nichts (einseitige oder keine Sprache).',
            ));
        }

        return new CheckResult('rtp', $label, CheckStatus::Warning, $detail . ' ' . t('Nicht angekommen: {ports}', [
            'ports' => implode(', ', $missing),
        ]), t('Die Weiterleitung deckt nicht den ganzen RTP-Bereich ab.') . ' ' . $forward);
    }

    private static function sipAlg(Facts $f): CheckResult
    {
        $label = t('SIP-ALG im Router');
        if (!$f->algTested) {
            return self::notChecked('sip_alg', $label);
        }
        if ($f->algError !== null) {
            return new CheckResult('sip_alg', $label, CheckStatus::Warning, t('Konnte nicht geprüft werden: {error}', [
                'error' => $f->algError,
            ]));
        }
        if (!$f->algReply) {
            return new CheckResult('sip_alg', $label, CheckStatus::Warning, t(
                'Keine Antwort auf das Test-INVITE.',
            ), t(
                'Ausgehendes SIP zur Gegenstelle wird blockiert oder verworfen. Das kann ein SIP-ALG sein. '
                . 'Läuft die Gegenstelle mit dem eingestellten SIP-Port?',
            ));
        }
        if ($f->algChanges !== []) {
            $lines = array_map(
                static fn (array $c): string => '„' . $c['sent'] . '“ → „' . $c['received'] . '“',
                array_slice($f->algChanges, 0, 3),
            );

            $detail = t('Erkannt: Der Router schreibt SIP-Nachrichten um. {lines}', [
                'lines' => implode('; ', $lines),
            ]);

            return new CheckResult('sip_alg', $label, CheckStatus::Error, $detail, t(
                'SIP-ALG (auch „SIP Helper“, „SIP Passthrough“ oder „SIP Fixup“) im Router abschalten. '
                . 'Es stört Asterisk: einseitige Sprache, Abbrüche nach 30 Sekunden, Telefone verlieren die Anmeldung.',
            ));
        }

        $detail = t('Nicht erkannt: Das Test-INVITE kam unverändert an.');

        return new CheckResult('sip_alg', $label, CheckStatus::Ok, $detail);
    }

    private static function tls(
        Facts $f,
        string $id,
        string $label,
        string $key,
        string $port,
        string $why,
    ): CheckResult {
        $r = self::probeResult($f, $key);
        if (!$r instanceof ProbeResultView) {
            return self::notChecked($id, $label);
        }
        if (!$r->reachable) {
            $hint = self::forwardHint($f, $key, $port, $why);

            return new CheckResult($id, $label, CheckStatus::Error, self::noConnection($r), $hint);
        }
        if (!$r->tls) {
            $detail = t('Port offen, aber kein TLS-Verbindungsaufbau.');

            return new CheckResult($id, $label, CheckStatus::Error, $detail, t(
                'Möglicherweise führt der Port zu einem anderen Gerät oder Dienst.',
            ));
        }
        $suffix = $r->response !== '' ? ' ' . t('SIP-Antwort: {response}', ['response' => $r->response]) : '';
        if ($f->tlsFingerprint === null) {
            return new CheckResult($id, $label, CheckStatus::Warning, t('TLS-Verbindung steht.') . $suffix, t(
                'Ob es dieser Server ist, lässt sich nicht bestätigen: Das Zertifikat unter /etc/cenx/tls '
                . 'ist nicht lesbar.',
            ));
        }
        if (strtolower($r->fingerprint) !== strtolower($f->tlsFingerprint)) {
            return new CheckResult($id, $label, CheckStatus::Error, t(
                'TLS-Verbindung steht, aber mit einem fremden Zertifikat.',
            ), t(
                'Der Port führt zu einem anderen Gerät (z. B. Router oder anderer Server). '
                . 'Weiterleitung {port} auf {ip} richten.',
                ['port' => $port, 'ip' => $f->localIp ?? '?'],
            ));
        }

        $detail = t('Von außen erreichbar, es antwortet dieser Server.') . $suffix;

        return new CheckResult($id, $label, CheckStatus::Ok, $detail);
    }

    private static function sipFailure(
        Facts $f,
        string $id,
        string $label,
        string $key,
        string $port,
        string $detail,
    ): CheckResult {
        if ($f->sipNets !== []) {
            return self::restricted($f, $id, $label, $detail);
        }

        return new CheckResult($id, $label, CheckStatus::Error, $detail, self::forwardHint(
            $f,
            $key,
            $port,
            t('Telefone unterwegs und Provider, die SIP an die Anlage schicken, erreichen sie sonst nicht. '
                . 'Wer nur über einen Provider mit Registrierung telefoniert und keine Telefone draußen hat, '
                . 'braucht den Port nicht.'),
        ));
    }

    private static function restricted(Facts $f, string $id, string $label, string $detail): CheckResult
    {
        return new CheckResult($id, $label, CheckStatus::Warning, $detail, t(
            'SIP ist unter Einstellungen > Netzwerk absichtlich auf {nets} beschränkt, die Gegenstelle liegt '
            . 'nicht darin. Für einen vollständigen Test ihre Adresse vorübergehend dort ergänzen.',
            ['nets' => implode(', ', array_map('strval', $f->sipNets))],
        ));
    }

    /** Hinweis, abhängig davon, ob der Dienst lokal überhaupt läuft. */
    private static function forwardHint(Facts $f, string $key, string $port, string $why): string
    {
        if (isset($f->local[$key]) && !$f->local[$key]) {
            return t('Der Dienst antwortet schon auf dem Server selbst nicht. Erst ihn in Gang bringen '
                . '(Asterisk bzw. Apache neu starten, Protokolle ansehen).');
        }
        $public = $f->publicIp();
        $behindNat = $public !== null && $f->localIp !== null && $f->localIp !== $public;
        $hint = $behindNat
            ? t('Auf dem Server läuft der Dienst. Im Router fehlt die Portweiterleitung {port} auf {ip}, '
                . 'oder eine Firewall davor blockiert.', [
                'port' => $port,
                'ip' => $f->localIp,
            ])
            : t('Auf dem Server läuft der Dienst. Eine Firewall vor dem Server (Provider, Rechenzentrum) '
                . 'blockiert {port}.', [
                'port' => $port,
            ]);
        if (!$f->firewallManaged) {
            $hint .= ' ' . t('Auch die Firewall auf dem Server selbst (ufw, iptables) prüfen.');
        }

        return $hint . ' ' . $why;
    }

    private static function notChecked(string $id, string $label): CheckResult
    {
        return new CheckResult($id, $label, CheckStatus::Skipped, t('Nur mit Gegenstelle von außen prüfbar.'));
    }

    private static function noConnection(ProbeResultView $r): string
    {
        return $r->error !== ''
            ? t('Von außen keine Verbindung ({error}).', ['error' => $r->error])
            : t('Von außen keine Verbindung.');
    }

    /** null: Gegenstelle nicht nutzbar; sonst das Ergebnis (evtl. leer) */
    private static function probeResult(Facts $f, string $key): ?ProbeResultView
    {
        if (!$f->probeConfigured || $f->probeError !== null) {
            return null;
        }

        return ProbeResultView::from($f->probe[$key] ?? []);
    }

    /**
     * @param list<\Cenx\Network\Cidr> $nets
     */
    private static function inNets(string $ip, array $nets): bool
    {
        foreach ($nets as $net) {
            if ($net->contains($ip)) {
                return true;
            }
        }

        return false;
    }

    private static function suggestNet(string $ip): string
    {
        $parts = explode('.', $ip);

        return count($parts) === 4 ? "{$parts[0]}.{$parts[1]}.{$parts[2]}.0/24" : $ip;
    }
}
