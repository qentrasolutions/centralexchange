<?php

declare(strict_types=1);

namespace Tx9\Meet;

use InvalidArgumentException;

/**
 * Passt die Konfigurationsdateien eines lokal installierten Jitsi Meet an
 * die Einstellungen von TX9 an. Reine Funktionen ohne Dateizugriff, damit
 * sie vollständig testbar sind; geschrieben wird von bin/tx9-system.
 *
 * TX9 ändert nur, was es braucht, und markiert eigene Abschnitte mit
 * „TX9 begin/end“. Ein erneuter Aufruf ersetzt diese Abschnitte, statt
 * etwas doppelt einzufügen. Alles andere bleibt wie vom Jitsi-Paket angelegt.
 */
final class JitsiFiles
{
    public const BEGIN = 'TX9 begin (bin/tx9-system jitsi-apply, wird überschrieben)';
    public const END = 'TX9 end';
    /** Markierungen aus der Zeit vor der Umbenennung: werden erkannt und ersetzt */
    public const LEGACY_BEGIN = 'CENX begin (bin/cenx-system jitsi-apply, wird überschrieben)';
    public const LEGACY_END = 'CENX end';
    /** Auf dem Jitsi-Server zu TX9 weitergeleitet (siehe apache()) */
    public const BRANDING_PATH = 'tx9-branding';
    public const LOGO_PATH = 'tx9-logo';

    /**
     * Prosody (/etc/prosody/conf.avail/<domain>.cfg.lua): Anmeldung nur mit
     * Token von TX9, höchstens N Personen je Raum.
     */
    public static function prosody(string $content, JitsiSettings $s): string
    {
        self::assertSafe($s);
        $domain = $s->domain;
        $lines = explode("\n", $content);
        $sections = self::luaSections($lines);

        $host = $sections['VirtualHost "' . $domain . '"'] ?? null;
        $muc = $sections['Component "conference.' . $domain . '" "muc"'] ?? null;
        if ($host === null || $muc === null) {
            throw new InvalidArgumentException("Prosody-Konfiguration für {$domain} nicht erkannt.");
        }

        // Von hinten nach vorne bearbeiten, damit die Zeilennummern stimmen
        $edits = [
            [$muc, self::mucSection(array_slice($lines, $muc[0], $muc[1] - $muc[0]), $s)],
            [$host, self::hostSection(array_slice($lines, $host[0], $host[1] - $host[0]), $s)],
        ];
        usort($edits, static fn (array $a, array $b): int => $b[0][0] <=> $a[0][0]);
        foreach ($edits as [[$start, $end], $replacement]) {
            array_splice($lines, $start, $end - $start, $replacement);
        }

        return implode("\n", $lines);
    }

    /** Paket jitsi-meet-tokens fehlt: Prosody kann Tokens nicht prüfen. */
    public const PROBLEM_PACKAGE = 'package';
    /** Prosody verlangt kein Token (z. B. „secure domain“ mit Benutzername und Passwort). */
    public const PROBLEM_AUTHENTICATION = 'authentication';
    /** App-ID in Prosody passt nicht zu TX9. */
    public const PROBLEM_APP_ID = 'app_id';
    /** Token-Geheimnis in Prosody passt nicht zu TX9. */
    public const PROBLEM_SECRET = 'app_secret';
    /** Raum-Prüfung (token_verification) im Konferenz-Modul fehlt. */
    public const PROBLEM_VERIFICATION = 'token_verification';

    /**
     * Prüft, ob Prosody die Tokens von TX9 annimmt. Lehnt Prosody ein Token
     * ab, zeigt Jitsi im Meeting „Authentifizierung benötigt“ mit Benutzername
     * und Passwort. Liefert die gefundenen Probleme (PROBLEM_*), leer = in Ordnung.
     *
     * @return list<string>
     */
    public static function tokenProblems(string $content, JitsiSettings $s, bool $tokensPackage): array
    {
        $problems = $tokensPackage ? [] : [self::PROBLEM_PACKAGE];
        $lines = explode("\n", $content);
        $sections = self::luaSections($lines);
        $host = $sections['VirtualHost "' . $s->domain . '"'] ?? null;
        $muc = $sections['Component "conference.' . $s->domain . '" "muc"'] ?? null;
        if ($host === null || $muc === null) {
            return [...$problems, self::PROBLEM_AUTHENTICATION];
        }
        $value = static function (string $key) use ($lines, $host): ?string {
            foreach (array_slice($lines, $host[0], $host[1] - $host[0]) as $line) {
                if (preg_match('/^\s*' . $key . '\s*=\s*"([^"]*)"/', $line, $m)) {
                    return $m[1];
                }
            }

            return null;
        };
        if ($value('authentication') !== 'token') {
            $problems[] = self::PROBLEM_AUTHENTICATION;
        }
        if ($value('app_id') !== $s->appId) {
            $problems[] = self::PROBLEM_APP_ID;
        }
        $secret = $value('app_secret');
        if ($secret === null || !hash_equals($s->appSecret, $secret)) {
            $problems[] = self::PROBLEM_SECRET;
        }
        $mucText = implode("\n", array_slice($lines, $muc[0], $muc[1] - $muc[0]));
        if (!preg_match('/^\s*"token_verification"/m', $mucText)) {
            $problems[] = self::PROBLEM_VERIFICATION;
        }

        return $problems;
    }

    /**
     * Jitsi-Weboberfläche (/etc/jitsi/meet/<domain>-config.js): Firmenlogo
     * über dynamisches Branding, keine Werbung für die Jitsi-App, kein
     * Anlegen von Räumen über die Startseite.
     */
    public static function meetConfig(string $content, JitsiSettings $s): string
    {
        $brandingUrl = $s->baseUrl() . '/' . self::BRANDING_PATH;
        $lines = [
            '// ' . self::BEGIN,
            'config.disableDeepLinking = true;',
            'config.enableWelcomePage = false;',
            'config.requireDisplayName = true;',
            'config.prejoinConfig = { enabled: true };',
            'config.disableThirdPartyRequests = true;',
            'config.analytics = { disabled: true };',
            'config.disableInviteFunctions = true;',
            'config.doNotStoreRoom = true;',
        ];
        if ($s->branding) {
            if (!preg_match('/^[a-z0-9.-]+$/', $s->domain)) {
                throw new InvalidArgumentException('Ungültige Domain.');
            }
            $lines[] = "config.dynamicBrandingUrl = '{$brandingUrl}';";
        }
        $lines[] = '// ' . self::END;

        return self::replaceBlock($content, '// ', implode("\n", $lines));
    }

    /**
     * Videobridge (/etc/jitsi/videobridge/jvb.conf, HOCON): Medien-Port. Spätere
     * Angaben überschreiben frühere, deshalb genügt ein Block am Ende.
     */
    public static function videobridge(string $content, JitsiSettings $s): string
    {
        $block = implode("\n", [
            '# ' . self::BEGIN,
            'videobridge.ice.udp.port = ' . $s->jvbPort,
            '# ' . self::END,
        ]);

        return self::replaceBlock($content, '# ', $block);
    }

    /**
     * Apache-Site von Jitsi (/etc/apache2/sites-available/<domain>.conf):
     * Let's Encrypt muss den Namen über HTTP prüfen können (statt alles auf
     * HTTPS umzuleiten), und sobald das Zertifikat von TX9 den Namen des
     * Jitsi-Servers enthält, verwendet Jitsi dasselbe Zertifikat.
     */
    public static function apache(
        string $content,
        string $acmeDir,
        ?string $certFile = null,
        ?string $keyFile = null,
    ): string {
        foreach ([$acmeDir, $certFile ?? '/', $keyFile ?? '/'] as $path) {
            if (!preg_match('#^/[A-Za-z0-9/._-]*$#', $path)) {
                throw new InvalidArgumentException('Ungültiger Pfad.');
            }
        }
        // Eigene Abschnitte (auch mit den Markierungen vor der Umbenennung) entfernen,
        // damit sie unten frisch eingesetzt werden
        foreach ([[self::BEGIN, self::END], [self::LEGACY_BEGIN, self::LEGACY_END]] as [$begin, $end]) {
            $content = (string) preg_replace(
                '/^[ \t]*# ' . preg_quote($begin, '/') . '.*?# ' . preg_quote($end, '/') . '[ \t]*\n/sm',
                '',
                $content,
            );
        }
        $acme = rtrim($acmeDir, '/') . '/.well-known/acme-challenge';
        $http = implode("\n", [
            '    # ' . self::BEGIN,
            '    # Let\'s Encrypt prüft den Namen über HTTP, alles andere geht auf HTTPS',
            '    Alias /.well-known/acme-challenge/ ' . $acme . '/',
            '    <Directory ' . $acme . '>',
            '        Require all granted',
            '        Options None',
            '        AllowOverride None',
            '        ForceType text/plain',
            '    </Directory>',
            '    RewriteEngine On',
            '    RewriteCond %{REQUEST_URI} !^/\\.well-known/acme-challenge/',
            '    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]',
            '    # ' . self::END,
        ]) . "\n";
        $https = implode("\n", [
            '    # ' . self::BEGIN,
            '    # Firmenlogo von TX9 auf demselben Server (dynamisches Branding)',
            '    SSLProxyEngine on',
            '    SSLProxyVerify none',
            '    SSLProxyCheckPeerName off',
            '    SSLProxyCheckPeerExpire off',
            '    ProxyPass /' . self::BRANDING_PATH . ' https://127.0.0.1/meet/branding',
            '    ProxyPass /' . self::LOGO_PATH . ' https://127.0.0.1/branding/logo',
            '    # ' . self::END,
        ]) . "\n";

        $content = (string) preg_replace_callback(
            '#(<VirtualHost\s+[^>]*:(80|443)>[^\n]*\n)(.*?)(</VirtualHost>)#s',
            static function (array $m) use ($http, $https): string {
                if ($m[2] === '443') {
                    return $m[1] . $https . $m[3] . $m[4];
                }
                // Pauschale Umleitung auf HTTPS ersetzen (sonst scheitert die Prüfung)
                $body = (string) preg_replace('/^[ \t]*Redirect\s+(permanent\s+)?\/\s+\S+[ \t]*\n/m', '', $m[3]);

                return $m[1] . $http . $body . $m[4];
            },
            $content,
        );
        if ($certFile !== null && $keyFile !== null) {
            $content = (string) preg_replace(
                ['/^(\s*)SSLCertificateFile\s+.*$/m', '/^(\s*)SSLCertificateKeyFile\s+.*$/m'],
                ['${1}SSLCertificateFile ' . $certFile, '${1}SSLCertificateKeyFile ' . $keyFile],
                $content,
            );
        }

        return $content;
    }

    /**
     * @param list<string> $section
     * @return list<string>
     */
    private static function hostSection(array $section, JitsiSettings $s): array
    {
        $out = [];
        $done = false;
        foreach ($section as $line) {
            if (self::isMarker($line)) {
                continue;
            }
            if (preg_match('/^\s*(--\s*)?(app_id|app_secret|allow_empty_token)\s*=/', $line)) {
                continue; // alte (auch auskommentierte) Werte entfernen, TX9 setzt sie neu
            }
            if (!$done && preg_match('/^(\s*)authentication\s*=\s*"[^"]*"(.*)$/', $line, $m)) {
                $indent = $m[1] === '' ? '    ' : $m[1];
                $out[] = $m[1] . 'authentication = "token"' . $m[2];
                $out[] = $indent . '-- ' . self::BEGIN;
                $out[] = $indent . 'app_id = "' . $s->appId . '"';
                $out[] = $indent . 'app_secret = "' . $s->appSecret . '"';
                $out[] = $indent . 'allow_empty_token = false';
                $out[] = $indent . '-- ' . self::END;
                $done = true;
                continue;
            }
            $out[] = $line;
        }
        if (!$done) {
            throw new InvalidArgumentException('Zeile „authentication“ in der Prosody-Konfiguration fehlt.');
        }

        return $out;
    }

    /**
     * @param list<string> $section
     * @return list<string>
     */
    private static function mucSection(array $section, JitsiSettings $s): array
    {
        $out = [];
        $inModules = false;
        $hasMax = false;
        $hasToken = false;
        $hasAffiliation = false;
        foreach ($section as $i => $line) {
            if (self::isMarker($line)) {
                continue;
            }
            if (preg_match('/^\s*(muc_max_occupants|muc_access_whitelist)\s*=/', $line)) {
                continue;
            }
            if (preg_match('/^\s*modules_enabled\s*=\s*\{/', $line)) {
                $inModules = true;
            }
            if ($inModules) {
                if (preg_match('/^(\s*)--\s*"token_verification"\s*;?/', $line, $m)) {
                    $line = $m[1] . '"token_verification";';
                }
                $hasToken = $hasToken || preg_match('/^\s*"token_verification"/', $line) === 1;
                $hasMax = $hasMax || preg_match('/^\s*"muc_max_occupants"/', $line) === 1;
                $hasAffiliation = $hasAffiliation || preg_match('/^\s*"token_affiliation"/', $line) === 1;
                if (str_contains($line, '}')) {
                    $inModules = false;
                    $indent = preg_match('/^(\s*)/', $section[$i - 1] ?? '', $m) ? $m[1] : '        ';
                    $indent = $indent === '' ? '        ' : $indent;
                    if (!$hasToken) {
                        $out[] = $indent . '"token_verification";';
                    }
                    if (!$hasMax) {
                        $out[] = $indent . '"muc_max_occupants";';
                    }
                    // Moderator ist, wem TX9 das im Token bescheinigt (Konten), nicht wer zuerst kommt
                    if (!$hasAffiliation) {
                        $out[] = $indent . '"token_affiliation";';
                    }
                }
            }
            $out[] = $line;
            if ($i === 0) {
                $out[] = '    -- ' . self::BEGIN;
                $out[] = '    muc_max_occupants = ' . $s->maxParticipants;
                // Die Steuerung von Jitsi (focus) zählt nicht als Person
                $out[] = '    muc_access_whitelist = { "focus@auth.' . $s->domain . '" }';
                $out[] = '    -- ' . self::END;
            }
        }

        return $out;
    }

    /**
     * Abschnitte einer Prosody-Datei: Kopfzeile => [erste Zeile, Ende exklusiv].
     *
     * @param list<string> $lines
     * @return array<string, array{0: int, 1: int}>
     */
    private static function luaSections(array $lines): array
    {
        $starts = [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^(VirtualHost|Component)\s+("[^"]+"(\s+"[^"]+")?)/', $line, $m)) {
                $starts[] = [$i, $m[1] . ' ' . preg_replace('/\s+/', ' ', $m[2])];
            }
        }
        $sections = [];
        foreach ($starts as $n => [$line, $name]) {
            $sections[$name] = [$line, $starts[$n + 1][0] ?? count($lines)];
        }

        return $sections;
    }

    private static function replaceBlock(string $content, string $comment, string $block): string
    {
        foreach ([[self::BEGIN, self::END], [self::LEGACY_BEGIN, self::LEGACY_END]] as [$begin, $end]) {
            $pattern = '/\n?' . preg_quote($comment . $begin, '/') . '.*?'
                . preg_quote($comment . $end, '/') . '\n?/s';
            $content = (string) preg_replace($pattern, "\n", $content);
        }
        $content = rtrim($content, "\n");

        return $content . "\n\n" . $block . "\n";
    }

    private static function isMarker(string $line): bool
    {
        return str_contains($line, self::BEGIN) || str_contains($line, '-- ' . self::END)
            || str_contains($line, self::LEGACY_BEGIN) || str_contains($line, '-- ' . self::LEGACY_END);
    }

    /**
     * Werte landen in Lua-Strings: nichts durchlassen, was sie beenden könnte.
     */
    private static function assertSafe(JitsiSettings $s): void
    {
        foreach ([$s->appId, $s->appSecret, $s->domain] as $value) {
            if (preg_match('/["\\\\\n\r]/', $value)) {
                throw new InvalidArgumentException('Unzulässige Zeichen in den Jitsi-Einstellungen.');
            }
        }
        if ($s->domain === '' || $s->appSecret === '') {
            throw new InvalidArgumentException('Domain und Token-Geheimnis fehlen.');
        }
    }
}
