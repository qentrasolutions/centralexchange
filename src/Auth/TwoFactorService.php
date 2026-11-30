<?php

declare(strict_types=1);

namespace CentralExchange\Auth;

use CentralExchange\Security\SecretBox;
use CentralExchange\Security\Totp;
use CentralExchange\Settings\SettingsRepository;
use PDO;

/**
 * Zwei-Faktor-Anmeldung (NF-SEC-04). Der Administrator stellt global ein,
 * ob der zweite Faktor aus, freiwillig oder für Admin-Rollen Pflicht ist.
 */
final class TwoFactorService
{
    public const RECOVERY_CODE_COUNT = 10;

    public function __construct(
        private readonly PDO $pdo,
        private readonly SecretBox $box,
        private readonly SettingsRepository $settings,
    ) {
    }

    public function mode(): TwoFactorMode
    {
        return TwoFactorMode::tryFrom($this->settings->get('two_factor_mode')) ?? TwoFactorMode::RequiredForAdmins;
    }

    public function setMode(TwoFactorMode $mode): void
    {
        $this->settings->set('two_factor_mode', $mode->value);
    }

    public function isEnabled(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT totp_enabled FROM users WHERE id = ?');
        $stmt->execute([$userId]);

        return (bool) $stmt->fetchColumn();
    }

    /** Wird bei der Anmeldung ein Code abgefragt? */
    public function isRequiredAtLogin(int $userId): bool
    {
        return $this->mode() !== TwoFactorMode::Disabled && $this->isEnabled($userId);
    }

    /** Muss das Konto den zweiten Faktor einrichten, bevor es weiterarbeiten darf? */
    public function mustEnroll(User $user): bool
    {
        return $this->mode() === TwoFactorMode::RequiredForAdmins
            && $user->role->canAccessAdmin()
            && !$this->isEnabled($user->id);
    }

    /** Darf das Konto den zweiten Faktor selbst ausschalten? */
    public function canDisable(User $user): bool
    {
        return match ($this->mode()) {
            TwoFactorMode::Disabled, TwoFactorMode::Optional => true,
            TwoFactorMode::RequiredForAdmins => !$user->role->canAccessAdmin(),
        };
    }

    /**
     * Schließt die Einrichtung ab, wenn der Code zum neuen Geheimnis passt.
     *
     * @return list<string>|null Wiederherstellungscodes im Klartext (nur jetzt sichtbar), null bei falschem Code
     */
    public function enable(int $userId, string $secret, string $code, int $now): ?array
    {
        $step = Totp::verify($secret, $code, $now);
        if ($step === null) {
            return null;
        }

        $this->pdo->prepare(
            'UPDATE users SET totp_secret = ?, totp_enabled = 1, totp_last_timestep = ? WHERE id = ?',
        )->execute([$this->box->encrypt($secret), $step, $userId]);

        return $this->regenerateRecoveryCodes($userId);
    }

    public function disable(int $userId): void
    {
        $this->pdo->prepare(
            'UPDATE users SET totp_secret = NULL, totp_enabled = 0, totp_last_timestep = NULL WHERE id = ?',
        )->execute([$userId]);
        $this->pdo->prepare('DELETE FROM user_recovery_codes WHERE user_id = ?')->execute([$userId]);
    }

    /**
     * Prüft einen TOTP-Code oder einen Wiederherstellungscode.
     */
    public function verify(int $userId, string $input, int $now): TwoFactorCheck
    {
        $stmt = $this->pdo->prepare(
            'SELECT totp_secret, totp_last_timestep FROM users WHERE id = ? AND totp_enabled = 1',
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if ($row === false || $row['totp_secret'] === null) {
            return TwoFactorCheck::Invalid;
        }

        $input = trim($input);
        $secret = $this->box->decrypt((string) $row['totp_secret']);
        $last = $row['totp_last_timestep'] === null ? null : (int) $row['totp_last_timestep'];
        $step = Totp::verify($secret, $input, $now, $last);
        if ($step !== null) {
            // Bedingtes Update: gewinnt bei zwei gleichzeitigen Anmeldungen nur eine.
            $update = $this->pdo->prepare(
                'UPDATE users SET totp_last_timestep = ?'
                . ' WHERE id = ? AND (totp_last_timestep IS NULL OR totp_last_timestep < ?)',
            );
            $update->execute([$step, $userId, $step]);

            return $update->rowCount() === 1 ? TwoFactorCheck::Totp : TwoFactorCheck::Invalid;
        }

        return $this->useRecoveryCode($userId, $input) ? TwoFactorCheck::RecoveryCode : TwoFactorCheck::Invalid;
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(int $userId): array
    {
        $this->pdo->prepare('DELETE FROM user_recovery_codes WHERE user_id = ?')->execute([$userId]);
        $insert = $this->pdo->prepare('INSERT INTO user_recovery_codes (user_id, code_hash) VALUES (?, ?)');

        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $raw = strtolower(Totp::base32Encode(random_bytes(5)));
            $code = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
            $insert->execute([$userId, $this->box->mac(self::normalizeRecoveryCode($code))]);
            $codes[] = $code;
        }

        return $codes;
    }

    public function remainingRecoveryCodes(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM user_recovery_codes WHERE user_id = ? AND used_at IS NULL');
        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();
    }

    private function useRecoveryCode(int $userId, string $input): bool
    {
        $normalized = self::normalizeRecoveryCode($input);
        if (strlen($normalized) !== 8) {
            return false;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE user_recovery_codes SET used_at = ? WHERE user_id = ? AND code_hash = ? AND used_at IS NULL',
        );
        $stmt->execute([gmdate('Y-m-d H:i:s'), $userId, $this->box->mac($normalized)]);

        return $stmt->rowCount() === 1;
    }

    private static function normalizeRecoveryCode(string $code): string
    {
        return strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $code));
    }
}
