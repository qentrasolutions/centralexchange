<?php

declare(strict_types=1);

namespace Cenx\Provisioning\Redirect;

use Cenx\Backup\Target\HttpClient;
use Cenx\Provisioning\Provisioning;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Trägt Telefone beim Redirection-Dienst ihres Herstellers ein und merkt sich
 * das Ergebnis am Telefon (redirect_status, redirect_message).
 */
final class Redirector
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Provisioning $provisioning,
        private readonly RedirectSettings $settings,
        private readonly HttpClient $http,
    ) {
    }

    public function configured(string $vendor): bool
    {
        return $this->settings->configured($vendor);
    }

    /**
     * @return bool true, wenn der Dienst den Eintrag angenommen hat
     */
    public function register(int $phoneId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id, mac, vendor, serial_number FROM phones WHERE id = ?');
        $stmt->execute([$phoneId]);
        $phone = $stmt->fetch();
        if ($phone === false) {
            return false;
        }
        $vendor = (string) $phone['vendor'];
        $service = $this->settings->service($vendor, $this->http);
        if ($service === null) {
            $this->store($phoneId, 'error', t('Für diesen Hersteller ist kein Dienst eingerichtet.'));

            return false;
        }
        $access = $this->provisioning->phoneAccess($phoneId);
        if ($access === null) {
            return false;
        }
        $mac = (string) $phone['mac'];
        $url = match ($vendor) {
            'snom' => $access['url'] . 'snom' . $mac . '.xml',
            default => $access['url'],
        };
        if ($access['host'] === 'localhost') {
            $this->store($phoneId, 'error', t(
                'Die Anlage hat noch keine öffentliche Adresse. '
                    . 'Unter Einstellungen > Netzwerk den Hostnamen eintragen.',
            ));

            return false;
        }

        try {
            $service->register($mac, $url, $access['username'], $access['password'], (string) $phone['serial_number']);
        } catch (RuntimeException $e) {
            $this->store($phoneId, 'error', $e->getMessage());

            return false;
        } catch (Throwable $e) {
            $this->store($phoneId, 'error', t('Unerwarteter Fehler: {error}', ['error' => $e->getMessage()]));

            return false;
        }
        $this->store($phoneId, 'ok', t('Eingetragen bei {service}', ['service' => $service->name()]));

        return true;
    }

    private function store(int $phoneId, string $status, string $message): void
    {
        $this->pdo->prepare(
            'UPDATE phones SET redirect_status = ?, redirect_message = ?, redirect_at = ? WHERE id = ?',
        )->execute([$status, mb_substr($message, 0, 255), gmdate('Y-m-d H:i:s'), $phoneId]);
    }
}
