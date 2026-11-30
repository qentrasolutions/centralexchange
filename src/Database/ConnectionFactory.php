<?php

declare(strict_types=1);

namespace CentralExchange\Database;

use PDO;

final class ConnectionFactory
{
    /**
     * @param array{dsn: string, user?: string, password?: string} $config
     */
    public static function create(array $config): PDO
    {
        $pdo = new PDO($config['dsn'], $config['user'] ?? null, $config['password'] ?? null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            // Alle Zeitstempel in UTC speichern; Anzeige in lokaler Zeit übernimmt die Oberfläche.
            $pdo->exec("SET time_zone = '+00:00', NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        }

        return $pdo;
    }
}
