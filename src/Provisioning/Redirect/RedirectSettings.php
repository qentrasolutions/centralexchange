<?php

declare(strict_types=1);

namespace Cenx\Provisioning\Redirect;

use Cenx\Backup\Target\HttpClient;
use Cenx\Security\SecretBox;
use Cenx\Settings\SettingsRepository;
use InvalidArgumentException;
use Throwable;

/**
 * Zugänge zu den Redirection-Diensten von Yealink, Snom und Grandstream.
 * Secrets und Passwörter liegen verschlüsselt (app_key) in settings.
 */
final class RedirectSettings
{
    /** Felder, die verschlüsselt gespeichert und nie angezeigt werden. */
    public const SECRETS = ['yealink_secret', 'snom_secret', 'gdms_password', 'gdms_secret'];

    /** Alle Felder mit Vorgabe. */
    public const FIELDS = [
        'yealink_region' => 'https://eu-api.ymcs.yealink.com',
        'yealink_client_id' => '',
        'yealink_secret' => '',
        'snom_key_id' => '',
        'snom_secret' => '',
        'gdms_region' => 'eu.gdms.cloud',
        'gdms_username' => '',
        'gdms_password' => '',
        'gdms_client_id' => '',
        'gdms_secret' => '',
        'gdms_site_id' => '',
    ];

    /**
     * @param array<string, string> $values
     */
    private function __construct(public readonly array $values)
    {
    }

    /**
     * @param array<string, string> $s Inhalt der Tabelle settings
     */
    public static function fromSettings(array $s, ?SecretBox $box): self
    {
        $values = [];
        foreach (self::FIELDS as $name => $default) {
            $stored = (string) ($s['redirect_' . $name] ?? $default);
            if (in_array($name, self::SECRETS, true)) {
                $stored = self::decrypt($stored, $box);
            }
            $values[$name] = $stored;
        }

        return new self($values);
    }

    /**
     * Formular übernehmen. Leere Secret-Felder behalten den gespeicherten Wert,
     * außer die Kennung daneben wurde geleert (Dienst abgeschaltet).
     *
     * @param array<string, string> $in
     */
    public function withInput(array $in): self
    {
        $values = $this->values;
        foreach (self::FIELDS as $name => $default) {
            $value = trim($in[$name] ?? '');
            if (in_array($name, self::SECRETS, true) && $value === '') {
                continue;
            }
            if (mb_strlen($value) > 200) {
                throw new InvalidArgumentException(t('Eingabe zu lang.'));
            }
            $values[$name] = $value;
        }
        if (!array_key_exists($values['yealink_region'], YealinkYmcs::REGIONS)) {
            $values['yealink_region'] = self::FIELDS['yealink_region'];
        }
        if (!array_key_exists($values['gdms_region'], GrandstreamGdms::REGIONS)) {
            $values['gdms_region'] = self::FIELDS['gdms_region'];
        }
        if ($values['gdms_site_id'] !== '' && !ctype_digit($values['gdms_site_id'])) {
            throw new InvalidArgumentException(t('GDMS-Standort: bitte die Nummer (Site-ID) eingeben.'));
        }
        if ($values['yealink_client_id'] === '') {
            $values['yealink_secret'] = '';
        }
        if ($values['snom_key_id'] === '') {
            $values['snom_secret'] = '';
        }
        if ($values['gdms_client_id'] === '') {
            $values['gdms_secret'] = '';
            $values['gdms_password'] = '';
        }

        return new self($values);
    }

    public function save(SettingsRepository $settings, SecretBox $box): void
    {
        foreach ($this->values as $name => $value) {
            if (in_array($name, self::SECRETS, true) && $value !== '') {
                $value = base64_encode($box->encrypt($value));
            }
            $settings->set('redirect_' . $name, $value);
        }
    }

    public function configured(string $vendor): bool
    {
        $v = $this->values;

        return match ($vendor) {
            'yealink' => $v['yealink_client_id'] !== '' && $v['yealink_secret'] !== '',
            'snom' => $v['snom_key_id'] !== '' && $v['snom_secret'] !== '',
            'grandstream' => $v['gdms_client_id'] !== '' && $v['gdms_secret'] !== ''
                && $v['gdms_username'] !== '' && $v['gdms_password'] !== '',
            default => false,
        };
    }

    public function service(string $vendor, HttpClient $http): ?RedirectService
    {
        if (!$this->configured($vendor)) {
            return null;
        }
        $v = $this->values;

        return match ($vendor) {
            'yealink' => new YealinkYmcs($http, $v['yealink_region'], $v['yealink_client_id'], $v['yealink_secret']),
            'snom' => new SnomSraps($http, $v['snom_key_id'], $v['snom_secret']),
            'grandstream' => new GrandstreamGdms(
                $http,
                $v['gdms_region'],
                $v['gdms_username'],
                $v['gdms_password'],
                $v['gdms_client_id'],
                $v['gdms_secret'],
                $v['gdms_site_id'],
            ),
            default => null,
        };
    }

    private static function decrypt(string $stored, ?SecretBox $box): string
    {
        if ($stored === '' || $box === null) {
            return '';
        }
        try {
            $raw = base64_decode($stored, true);

            return $raw === false ? '' : $box->decrypt($raw);
        } catch (Throwable) {
            return '';
        }
    }
}
