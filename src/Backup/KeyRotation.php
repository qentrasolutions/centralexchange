<?php

declare(strict_types=1);

namespace Cenx\Backup;

use Cenx\Security\SecretBox;
use PDO;
use RuntimeException;

/**
 * Nach dem Einspielen einer Sicherung von einem anderen Server: Geheimnisse,
 * die mit dem app_key des alten Servers verschlüsselt sind, mit dem app_key
 * dieses Servers neu verschlüsseln. So bleiben zweite Faktoren, Passwörter
 * der Speicherziele und die Backup-Passphrase gültig, ohne config.php zu ändern.
 */
final class KeyRotation
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SecretBox $from,
        private readonly SecretBox $to,
    ) {
    }

    /**
     * @return list<string> Hinweise für den Bericht
     */
    public function rotate(): array
    {
        $notes = [];
        $from = new SecretField($this->from);
        $to = new SecretField($this->to);

        $count = 0;
        $update = $this->pdo->prepare('UPDATE users SET totp_secret = ? WHERE id = ?');
        $rows = $this->pdo->query('SELECT id, totp_secret FROM users WHERE totp_secret IS NOT NULL')->fetchAll();
        foreach ($rows as $row) {
            try {
                $update->execute([$this->to->encrypt($this->from->decrypt((string) $row['totp_secret'])), $row['id']]);
                $count++;
            } catch (RuntimeException) {
                $this->pdo->prepare(
                    'UPDATE users SET totp_secret = NULL, totp_enabled = 0, totp_last_timestep = NULL WHERE id = ?',
                )->execute([$row['id']]);
                $notes[] = "Zweiter Faktor von Konto {$row['id']} war nicht lesbar und wurde zurückgesetzt.";
            }
        }
        if ($count > 0) {
            $notes[] = "Zweiter Faktor von {$count} Konten auf den Schlüssel dieses Servers umgestellt.";
        }

        // Wiederherstellungscodes sind nur als HMAC gespeichert und lassen sich nicht umschlüsseln.
        $deleted = (int) $this->pdo->exec('DELETE FROM user_recovery_codes');
        if ($deleted > 0) {
            $notes[] = 'Wiederherstellungscodes des zweiten Faktors sind auf diesem Server ungültig'
                . ' und müssen unter „Mein Konto“ neu erzeugt werden.';
        }

        $settings = $this->pdo->query('SELECT name, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($settings as $name => $value) {
            if (SecretField::isSealed((string) $value)) {
                $this->pdo->prepare('UPDATE settings SET value = ? WHERE name = ?')
                    ->execute([$to->seal($from->open((string) $value)), $name]);
            }
        }

        foreach ($this->pdo->query('SELECT id, config FROM backup_targets')->fetchAll() as $row) {
            $config = json_decode((string) $row['config'], true) ?: [];
            foreach ($config as $field => $value) {
                if (is_string($value) && SecretField::isSealed($value)) {
                    $config[$field] = $to->seal($from->open($value));
                }
            }
            $this->pdo->prepare('UPDATE backup_targets SET config = ? WHERE id = ?')->execute([
                json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $row['id'],
            ]);
        }

        return $notes;
    }
}
