<?php

/*
 * Vorlage für config/config.php. Kopieren, anpassen, nie ins Repository einchecken.
 *   cp config/config.example.php config/config.php
 */

return [
    'app_name' => 'CENX',

    // Nur in der Entwicklung: zeigt Fehlerdetails im Browser.
    'debug' => false,

    // Session-Cookie nur über HTTPS senden, auch wenn PHP hinter einem
    // TLS-terminierenden Proxy läuft (NF-SEC-01).
    'force_secure_cookie' => true,

    // Schlüssel für verschlüsselte Geheimnisse (z. B. zweiter Faktor). Erzeugen mit:
    //   bin/cenx key:generate
    // Nach dem ersten Einsatz nicht mehr ändern, sonst sind eingerichtete zweite Faktoren ungültig.
    'app_key' => '',

    // Asterisk-Anbindung. Ohne diesen Abschnitt zeigt das Dashboard „nicht verbunden“.
    'asterisk' => [
        'ami' => [
            'host' => '127.0.0.1',
            'port' => 5038,
            'username' => 'cenx',
            'secret' => '',
        ],
        // Hierhin schreibt das Webinterface die erzeugten Dateien (www-data braucht Schreibrecht).
        'config_dir' => '/etc/asterisk/cenx',
    ],

    // Zertifikat für Apache und Asterisk (Einstellungen > Zertifikat) und der privilegierte Helfer,
    // den das Webinterface über sudo aufruft. Die Vorgaben passen zu install.sh.
    // 'tls_dir' => '/etc/cenx/tls',
    // 'system_helper' => '/usr/local/sbin/cenx-system',
    // Webroot für Let's Encrypt; dort liegt auch die Kennung für die Firewall-Prüfung.
    // 'acme_dir' => '/var/lib/cenx/acme',
    // Warteschlange für ausgehende E-Mails (Einstellungen > E-Mail); Asterisk legt Sprachnachrichten
    // über bin/cenx-sendmail dort ab, bin/cenx mail:run verschickt sie.
    // 'mail_spool_dir' => '/var/spool/cenx-mail',
    // Fax: Austausch mit Asterisk (in/, out/) und Archiv der PDFs; die Vorgaben passen zu install.sh.
    // 'fax' => ['spool_dir' => '/var/spool/asterisk/cenx-fax', 'archive_dir' => '/var/lib/cenx/fax'],

    'database' => [
        'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=cenx;charset=utf8mb4',
        'user' => 'cenx',
        'password' => 'bitte-aendern',
    ],
];
