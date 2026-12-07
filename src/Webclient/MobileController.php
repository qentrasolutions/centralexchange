<?php

declare(strict_types=1);

namespace Tx9\Webclient;

use Tx9\Asterisk\AsteriskConfigurator;
use Tx9\Asterisk\ConfigGenerator;
use Tx9\Audit\AuditLogger;
use Tx9\Auth\Role;
use Tx9\Auth\User;
use Tx9\Controller\ModuleController;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Provisioning\MobileProvisioning;
use Tx9\Provisioning\Provisioning;
use Tx9\Security\QrCode;
use Tx9\Telephony\MobileDevices;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Smartphones per QR-Code verbinden: Im Webclient legt jede Person für ihre
 * Nebenstelle ein Gerät an und scannt den QR-Code mit der Softphone-App. Die
 * App ruft unter /mobile/provision/<token> einmal ihre Zugangsdaten ab.
 * Im Admin-Webinterface (Telefone) lassen sich Geräte sperren.
 */
final class MobileController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly MobileDevices $devices,
        private readonly Provisioning $provisioning,
        private readonly AsteriskConfigurator $configurator,
        private readonly AuditLogger $audit,
        private readonly ModuleController $modules,
    ) {
    }

    // ------------------------------------------------------------- Webclient

    public function list(Request $request, User $user): Response
    {
        return self::json([
            'available' => $this->extension($user) !== null,
            'devices' => $this->devices->forUser($user->id),
            'max' => MobileDevices::MAX_PER_EXTENSION,
        ]);
    }

    public function create(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        if ($ext === null) {
            return self::json(['error' => t('Ihrem Konto ist keine Nebenstelle zugeordnet.')], 422);
        }
        try {
            $created = $this->devices->create($user->id, $ext, $request->input('label'));
        } catch (InvalidArgumentException $e) {
            return self::json(['error' => $e->getMessage()], 422);
        }
        $url = 'https://' . $this->provisioning->host((string) $request->header('Host'))
            . '/mobile/provision/' . $created['token'];
        $this->audit->log(
            $user->id,
            $user->username,
            'webclient.mobile.create',
            'mobile_device',
            (string) $created['device']['id'],
            ['label' => (string) $created['device']['label'], 'extension' => (string) $ext['number']],
            $request->clientIp(),
        );

        return self::json([
            'device' => $created['device'],
            'url' => $url,
            'qr_svg' => QrCode::svg($url, 240),
            'expires_in' => MobileDevices::TOKEN_MINUTES * 60,
        ]);
    }

    public function delete(Request $request, User $user): Response
    {
        $id = (int) $request->input('id');
        $device = $this->devices->find($id);
        if ($device === null || (int) $device['user_id'] !== $user->id || !$this->devices->revoke($id, $user->id)) {
            return self::json(['error' => t('Dieses Smartphone gibt es nicht (mehr).')], 404);
        }
        $this->audit->log($user->id, $user->username, 'webclient.mobile.delete', 'mobile_device', (string) $id, [
            'label' => (string) $device['label'],
        ], $request->clientIp());

        $warning = $device['enrolled_at'] !== null ? $this->applyConfig() : null;

        return self::json(['devices' => $this->devices->forUser($user->id), 'warning' => $warning]);
    }

    // ------------------------------------------------- Abruf durch die App

    /**
     * GET /mobile/provision/<token>: einmalig die Zugangsdaten. Linphone bekommt
     * XML, wer JSON verlangt (Accept oder ?format=json), bekommt tx9-mobile/1.
     */
    public function provision(Request $request): Response
    {
        $token = substr($request->path, strlen('/mobile/provision/'));
        $userAgent = (string) $request->header('User-Agent');
        $result = $request->method === 'GET'
            ? $this->devices->enroll($token, $request->clientIp(), $userAgent)
            : null;
        if ($result === null) {
            return new Response(t('Dieser QR-Code ist abgelaufen oder wurde schon benutzt.') . "\n", 404, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Cache-Control' => 'no-store',
            ]);
        }
        ['device' => $device, 'extension' => $ext] = $result;
        $ext['mobile_devices'] = [['id' => (int) $device['id'], 'secret' => (string) $device['sip_secret']]];
        $this->audit->log((int) $device['user_id'], '', 'mobile.enrolled', 'mobile_device', (string) $device['id'], [
            'label' => (string) $device['label'],
            'extension' => (string) $ext['number'],
            'user_agent' => mb_substr($userAgent, 0, 120),
        ], $request->clientIp());
        // Endpunkt anlegen, bevor sich die App registriert
        $this->applyConfig();

        $tls = $this->configurator->tlsAvailable();
        [$sipPort, $sipTlsPort] = $this->provisioning->sipPorts();
        $host = $this->provisioning->host((string) $request->header('Host'));
        $account = [
            'display_name' => (string) $ext['display_name'],
            'extension' => (string) $ext['number'],
            'username' => ConfigGenerator::mobileEndpointName($ext, (int) $device['id']),
            'password' => (string) $device['sip_secret'],
            'domain' => $host,
            // Ohne Zertifikat TCP statt UDP: Die Verbindung bleibt im Hintergrund offen, Keepalives
            // halten sie im NAT, und Android weckt die App bei einem eingehenden INVITE zuverlässiger
            'transport' => $tls ? 'tls' : 'tcp',
            'port' => $tls ? $sipTlsPort : $sipPort,
            'srtp' => $tls,
            'server' => 'https://' . $host,
            'label' => (string) $device['label'],
            'carddav' => 'https://' . $host . CardDavController::PATH . '/',
            'carddav_realm' => CardDavController::REALM,
            // Ausweich-Knoten im Knotenverbund: zweites Konto mit denselben Zugangsdaten
            'backup' => $this->provisioning->meshBackupHost(),
            // Codecs wie am Endpunkt in Asterisk (Smartphone-App bzw. eigene Liste der Nebenstelle)
            'codecs' => $this->provisioning->codecs()->mobile($ext),
        ];
        $headers = ['Cache-Control' => 'no-store'];
        if ($request->wantsJson() || $request->query('format') === 'json') {
            return new Response(
                (string) json_encode(
                    MobileProvisioning::json($account),
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                ),
                200,
                $headers + ['Content-Type' => 'application/json; charset=utf-8'],
            );
        }

        return new Response(
            MobileProvisioning::linphoneXml($account),
            200,
            $headers + ['Content-Type' => 'application/xml; charset=utf-8'],
        );
    }

    // ------------------------------------------------------------- Admin

    /**
     * QR-Code für ein Smartphone eines Benutzers aus der Verwaltung (Benutzer > Allgemein).
     * Das Gerät gehört dem Konto, das der Nebenstelle zugeordnet ist, wie im Webclient.
     */
    public function adminCreate(Request $request, User $user): Response
    {
        if (!in_array($user->role, [Role::SystemAdmin, Role::TelephonyAdmin], true)) {
            return self::json(['error' => t('Dafür fehlt die Berechtigung.')], 403);
        }
        $stmt = $this->pdo->prepare('SELECT * FROM extensions WHERE id = ?');
        $stmt->execute([(int) $request->input('id')]);
        $ext = $stmt->fetch();
        if ($ext === false) {
            return self::json(['error' => t('Den Benutzer gibt es nicht mehr.')], 404);
        }
        if ($ext['user_id'] === null || (int) $ext['enabled'] !== 1) {
            return self::json([
                'error' => t('Verfügbar, sobald der Benutzer gespeichert und aktiv ist und einen Web-Zugang hat.'),
            ], 422);
        }
        try {
            $created = $this->devices->create((int) $ext['user_id'], $ext, $request->input('label'));
        } catch (InvalidArgumentException $e) {
            return self::json(['error' => $e->getMessage()], 422);
        }
        $url = 'https://' . $this->provisioning->host((string) $request->header('Host'))
            . '/mobile/provision/' . $created['token'];
        $this->audit->log(
            $user->id,
            $user->username,
            'mobile.admin_create',
            'mobile_device',
            (string) $created['device']['id'],
            ['label' => (string) $created['device']['label'], 'extension' => (string) $ext['number']],
            $request->clientIp(),
        );

        return self::json([
            'device' => $created['device'],
            'qr_svg' => QrCode::svg($url, 240),
            'expires_in' => MobileDevices::TOKEN_MINUTES * 60,
        ]);
    }

    public function adminRevoke(Request $request, User $user): Response
    {
        if (!in_array($user->role, [Role::SystemAdmin, Role::TelephonyAdmin], true)) {
            return ModuleController::forbidden();
        }
        $id = (int) $request->input('id');
        $device = $this->devices->find($id);
        if ($device === null || !$this->devices->revoke($id)) {
            $this->modules->setFlash(null, t('Dieses Smartphone gibt es nicht (mehr).'));

            return Response::redirect('/phones');
        }
        $this->audit->log($user->id, $user->username, 'mobile.revoked', 'mobile_device', (string) $id, [
            'label' => (string) $device['label'],
        ], $request->clientIp());
        $warning = $this->applyConfig();
        $this->modules->setFlash(t('Smartphone „{label}“ gesperrt.', ['label' => (string) $device['label']]), $warning);

        return Response::redirect('/phones');
    }

    public function adminDelete(Request $request, User $user): Response
    {
        if (!in_array($user->role, [Role::SystemAdmin, Role::TelephonyAdmin], true)) {
            return ModuleController::forbidden();
        }
        if ($request->input('revoked') === '1') {
            $count = $this->devices->deleteRevoked();
            $this->audit->log($user->id, $user->username, 'mobile.deleted_revoked', 'mobile_device', null, [
                'count' => $count,
            ], $request->clientIp());
            $this->modules->setFlash(t('{count} gesperrte Smartphones gelöscht.', ['count' => $count]));

            return Response::redirect('/phones');
        }

        $device = $this->devices->delete((int) $request->input('id'));
        if ($device === null) {
            $this->modules->setFlash(null, t('Dieses Smartphone gibt es nicht (mehr).'));

            return Response::redirect('/phones');
        }
        $this->audit->log($user->id, $user->username, 'mobile.deleted', 'mobile_device', (string) $device['id'], [
            'label' => (string) $device['label'],
        ], $request->clientIp());
        // Ein noch aktives Gerät verliert dabei auch seinen SIP-Endpunkt
        $active = $device['enrolled_at'] !== null && $device['revoked_at'] === null;
        $warning = $active ? $this->applyConfig() : null;
        $this->modules->setFlash(t('Smartphone „{label}“ gelöscht.', ['label' => (string) $device['label']]), $warning);

        return Response::redirect('/phones');
    }

    /**
     * Sammelaktion für markierte Smartphones: sperren oder löschen.
     */
    public function adminBulk(Request $request, User $user): Response
    {
        if (!in_array($user->role, [Role::SystemAdmin, Role::TelephonyAdmin], true)) {
            return ModuleController::forbidden();
        }
        $action = $request->input('action');
        $ids = array_values(array_unique(array_map('intval', array_filter(
            $request->inputArray('ids'),
            static fn (mixed $id): bool => is_string($id) && ctype_digit($id),
        ))));
        if (!in_array($action, ['revoke', 'delete'], true) || $ids === []) {
            $this->modules->setFlash(null, $ids === []
                ? t('Keine Einträge markiert.')
                : t('Bitte eine Aktion wählen.'));

            return Response::redirect('/phones');
        }
        $done = 0;
        $changed = false;
        foreach ($ids as $id) {
            if ($action === 'revoke') {
                if ($this->devices->revoke($id)) {
                    $done++;
                    $changed = true;
                }
                continue;
            }
            $device = $this->devices->delete($id);
            if ($device !== null) {
                $done++;
                $changed = $changed || ($device['enrolled_at'] !== null && $device['revoked_at'] === null);
            }
        }
        $this->audit->log($user->id, $user->username, 'mobile.bulk_' . $action, 'mobile_device', null, [
            'ids' => $ids,
            'count' => $done,
        ], $request->clientIp());
        $warning = $changed ? $this->applyConfig() : null;
        $this->modules->setFlash($action === 'revoke'
            ? t('{count} Smartphone(s) gesperrt.', ['count' => $done])
            : t('{count} Smartphone(s) gelöscht.', ['count' => $done]), $warning);

        return Response::redirect('/phones');
    }

    // ------------------------------------------------------------- intern

    private function applyConfig(): ?string
    {
        try {
            $this->configurator->apply();
        } catch (Throwable $e) {
            error_log('[TX9] Smartphone übernehmen: ' . $e->getMessage());

            return t('Gespeichert, aber Asterisk konnte nicht neu geladen werden.');
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extension(User $user): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM extensions WHERE user_id = ? AND enabled = 1 ORDER BY number LIMIT 1',
        );
        $stmt->execute([$user->id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status)->withHeader('Cache-Control', 'no-store');
    }
}
