<?php

/*
 * Vorlage für config/config.php. Kopieren, anpassen, nie ins Repository einchecken.
 *   cp config/config.example.php config/config.php
 */

return [
    'app_name' => 'CentralExchange',

    // Nur in der Entwicklung: zeigt Fehlerdetails im Browser.
    'debug' => false,

    // Session-Cookie nur über HTTPS senden, auch wenn PHP hinter einem
    // TLS-terminierenden Proxy läuft (NF-SEC-01).
    'force_secure_cookie' => true,

    'database' => [
        'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=centralexchange;charset=utf8mb4',
        'user' => 'centralexchange',
        'password' => 'bitte-aendern',
    ],
];
