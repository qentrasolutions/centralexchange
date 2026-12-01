<?php

declare(strict_types=1);

namespace Cenx\Telephony;

use Cenx\Settings\SettingsRepository;
use InvalidArgumentException;
use PDO;

/**
 * Legt Nebenstellen an. Zugangsdaten werden immer erzeugt, nie vorgegeben
 * (NF-SEC-02). Benutzt vom Installer und später von der Verwaltungsseite.
 */
final class ExtensionService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * @return array<string, int|string> id, number, display_name, sip_username, sip_secret, voicemail_pin
     */
    public function create(string $number, string $displayName, string $email = ''): array
    {
        $length = (int) $this->settings->get('extension_length', '3');
        $number = ExtensionNumber::validate(trim($number), $length);
        $displayName = trim($displayName) !== ''
            ? trim($displayName)
            : t('Nebenstelle {number}', ['number' => $number]);
        if (mb_strlen($displayName) > 128) {
            throw new InvalidArgumentException(t('Der Name ist zu lang (höchstens 128 Zeichen).'));
        }
        $email = trim($email);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException(t('Ungültige E-Mail-Adresse: {email}', ['email' => $email]));
        }

        $exists = $this->pdo->prepare('SELECT COUNT(*) FROM extensions WHERE number = ?');
        $exists->execute([$number]);
        if ((int) $exists->fetchColumn() > 0) {
            throw new InvalidArgumentException(t('Nebenstelle {number} gibt es schon.', ['number' => $number]));
        }

        // Zufälliger Benutzername statt der Kurzwahl: SIP-Scanner probieren zuerst 100, 101 …
        $username = $number . '-' . strtolower(substr(SecretGenerator::generate(16), 0, 6));
        $secret = SecretGenerator::generate();
        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $this->pdo->prepare(
            'INSERT INTO extensions (number, display_name, email, sip_username, sip_secret, voicemail_pin)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        )->execute([$number, $displayName, $email === '' ? null : $email, $username, $secret, $pin]);

        return [
            'id' => (int) $this->pdo->lastInsertId(),
            'number' => $number,
            'display_name' => $displayName,
            'sip_username' => $username,
            'sip_secret' => $secret,
            'voicemail_pin' => $pin,
        ];
    }
}
