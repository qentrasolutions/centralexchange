<?php

declare(strict_types=1);

namespace Tx9\Controller;

use Tx9\Admin\Modules\PhonesModule;
use Tx9\Asterisk\ConfigGenerator;
use Tx9\Audit\AuditLogger;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Pbx\PbxEngine;
use Tx9\Provisioning\Provisioning;
use Tx9\Provisioning\Redirect\GrandstreamGdms;
use Tx9\Provisioning\Redirect\RedirectSettings;
use Tx9\Provisioning\Redirect\Redirector;
use Tx9\Provisioning\Redirect\YealinkYmcs;
use Tx9\Security\SecretBox;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\SecretGenerator;
use Tx9\View\View;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Auto-Provisioning der Tischtelefone (F-END-02): Erstzugang öffnen und
 * schließen, Passwort der Telefon-Weboberfläche, Zugänge zu den
 * Redirection-Diensten der Hersteller, Konfiguration per Knopfdruck neu laden
 * oder Telefon neu starten (SIP NOTIFY check-sync), unbekannte Telefone.
 */
final class PhoneProvisioningController
{
    /** SIP-NOTIFY-Ereignisse, die Yealink, Snom und Grandstream verstehen. */
    public const EVENT_RESYNC = 'check-sync;reboot=false';
    public const EVENT_REBOOT = 'check-sync;reboot=true';

    public function __construct(
        private readonly PDO $pdo,
        private readonly PhonesModule $phones,
        private readonly Provisioning $provisioning,
        private readonly Redirector $redirector,
        private readonly SettingsRepository $settings,
        private readonly ?SecretBox $box,
        private readonly PbxEngine $engine,
        private readonly ModuleController $modules,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    public function show(Request $request, User $user, ?string $error = null, int $status = 200): Response
    {
        if (!$this->phones->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $redirect = RedirectSettings::fromSettings($this->settings->all(), $this->box);
        $flash = $this->modules->flash();

        return new Response($this->view->render('phones/provisioning', [
            'title' => t('Provisionierung'),
            'access' => $this->provisioning->access((string) $request->header('Host')),
            'adminPassword' => $this->provisioning->adminPassword(),
            'redirect' => $redirect->values,
            'configured' => [
                'yealink' => $redirect->configured('yealink'),
                'snom' => $redirect->configured('snom'),
                'grandstream' => $redirect->configured('grandstream'),
            ],
            'yealinkRegions' => YealinkYmcs::REGIONS,
            'gdmsRegions' => GrandstreamGdms::REGIONS,
            'canEncrypt' => $this->box !== null,
            'notice' => $flash['notice'] ?? null,
            'error' => $error ?? ($flash['error'] ?? null),
        ], 'layout'), $status);
    }

    public function save(Request $request, User $user): Response
    {
        if (!$this->phones->canEdit($user)) {
            return ModuleController::forbidden();
        }
        try {
            $password = $request->input('admin_password');
            if ($request->input('admin_password_generate') === '1') {
                $password = SecretGenerator::generate(16);
            }
            $password = trim($password);
            if ($password !== '' && !preg_match('/^[A-Za-z0-9!#%+,.=@_-]{6,32}$/', $password)) {
                throw new InvalidArgumentException(t(
                    'Das Passwort der Telefone hat 6 bis 32 Zeichen: Buchstaben, Ziffern und ! # % + , . = @ _ -',
                ));
            }
            $in = [];
            foreach (array_keys(RedirectSettings::FIELDS) as $name) {
                $in[$name] = $request->input($name);
            }
            $redirect = RedirectSettings::fromSettings($this->settings->all(), $this->box)->withInput($in);
            $secretsGiven = array_filter(RedirectSettings::SECRETS, static fn (string $n): bool => $in[$n] !== '');
            if ($this->box === null && $secretsGiven !== []) {
                throw new InvalidArgumentException(t(
                    'Ohne app_key in der Konfiguration kann TX9 keine Zugänge verschlüsselt speichern.',
                ));
            }
        } catch (InvalidArgumentException $e) {
            return $this->show($request, $user, $e->getMessage(), 422);
        }

        $this->settings->set('phone_admin_password', $password);
        if ($this->box !== null) {
            $redirect->save($this->settings, $this->box);
        }
        $this->log($user, $request, 'phone.provisioning_settings', 'settings', 'provisioning', [
            'admin_password' => $password === '' ? 'leer' : 'gesetzt',
            'yealink' => $redirect->configured('yealink'),
            'snom' => $redirect->configured('snom'),
            'grandstream' => $redirect->configured('grandstream'),
        ]);
        $this->modules->setFlash(t('Gespeichert. Telefone übernehmen das beim nächsten Abruf der Konfiguration.'));

        return Response::redirect('/phones/provisioning');
    }

    public function enrollment(Request $request, User $user): Response
    {
        if (!$this->phones->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $action = $request->input('action');
        switch ($action) {
            case 'open':
                $until = $this->provisioning->openEnrollment();
                $notice = t('Erstzugang geöffnet bis {time} UTC.', ['time' => $until]);
                break;
            case 'close':
                $this->provisioning->closeEnrollment();
                $notice = t('Erstzugang geschlossen.');
                break;
            case 'regenerate':
                $this->provisioning->regenerateAccess();
                $notice = t('Neuer Erstzugang erzeugt. Der alte gilt nicht mehr.');
                break;
            default:
                return Response::redirect('/phones/provisioning');
        }
        $this->log($user, $request, 'phone.enrollment_' . $action, 'settings', 'provisioning', []);
        $this->modules->setFlash($notice);

        return Response::redirect('/phones/provisioning');
    }

    /**
     * Konfiguration neu laden (oder Telefon neu starten) per SIP NOTIFY.
     * Mit all=1 für alle Telefone mit Nebenstelle.
     */
    public function resync(Request $request, User $user): Response
    {
        if (!$this->phones->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $reboot = $request->input('reboot') === '1';
        $event = $reboot ? self::EVENT_REBOOT : self::EVENT_RESYNC;
        $all = $request->input('all') === '1';
        $sql = 'SELECT p.id, e.sip_username FROM phones p JOIN extensions e ON e.id = p.extension_id';
        if ($all) {
            $stmt = $this->pdo->query($sql);
        } else {
            $stmt = $this->pdo->prepare($sql . ' WHERE p.id = ?');
            $stmt->execute([(int) $request->input('id')]);
        }
        $rows = $stmt->fetchAll();
        $back = $all ? '/phones' : '/phones/config?id=' . (int) $request->input('id');
        if ($rows === []) {
            $this->modules->setFlash(
                null,
                t('Kein Telefon mit Nebenstelle: Ohne Anmeldung erreicht TX9 das Telefon nicht.'),
            );

            return Response::redirect($back);
        }
        $sent = [];
        $failed = null;
        foreach ($rows as $row) {
            $endpoint = ConfigGenerator::endpointName($row);
            if (isset($sent[$endpoint])) {
                continue;
            }
            try {
                $this->engine->notifyEndpoint($endpoint, $event);
                $sent[$endpoint] = true;
            } catch (Throwable $e) {
                $failed = $e->getMessage();
            }
        }
        $target = $all ? 'all' : (string) $rows[0]['id'];
        $this->log($user, $request, $reboot ? 'phone.reboot' : 'phone.resync', 'phone', $target, [
            'count' => count($sent),
        ]);
        if ($sent === []) {
            $this->modules->setFlash(null, t('Telefon nicht erreicht: {error}', ['error' => (string) $failed]));
        } elseif ($reboot) {
            $this->modules->setFlash(t('Neustart an {count} Telefon(e) geschickt.', ['count' => count($sent)]));
        } else {
            $this->modules->setFlash(t(
                'Aufforderung zum Neuladen an {count} Telefon(e) geschickt. '
                    . 'Angemeldete Telefone holen ihre Konfiguration jetzt neu.',
                ['count' => count($sent)],
            ));
        }

        return Response::redirect($back);
    }

    /**
     * Verbindung aller Telefone umstellen (Telefone > Verschlüsselung): TLS mit
     * SRTP oder zurück auf UDP/TCP. Für eine Auswahl gibt es die Sammelaktion.
     */
    public function transport(Request $request, User $user): Response
    {
        if (!$this->phones->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $transport = $request->input('transport');
        $ids = array_map('intval', $this->pdo->query('SELECT id FROM phones ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        try {
            $notice = $this->phones->setTransport($ids, $transport);
        } catch (InvalidArgumentException $e) {
            $this->modules->setFlash(null, $ids === [] ? t('Noch keine Telefone angelegt.') : $e->getMessage());

            return Response::redirect('/phones');
        }
        $this->log($user, $request, 'phone.transport_all', 'phone', 'all', [
            'transport' => $transport,
            'count' => count($ids),
        ]);
        $this->modules->apply($this->phones, $notice);

        return Response::redirect('/phones');
    }

    /** Telefon beim Redirection-Dienst des Herstellers eintragen (oder erneut eintragen). */
    public function redirect(Request $request, User $user): Response
    {
        if (!$this->phones->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $id = (int) $request->input('id');
        if ($this->phones->find($id) === null) {
            return Response::redirect('/phones');
        }
        $ok = $this->redirector->register($id);
        $phone = $this->phones->find($id) ?? [];
        $this->log($user, $request, 'phone.redirect', 'phone', (string) $id, ['ok' => $ok]);
        if ($ok) {
            $this->modules->setFlash((string) $phone['redirect_message']);
        } else {
            $this->modules->setFlash(null, (string) ($phone['redirect_message'] ?? ''));
        }

        return Response::redirect('/phones/config?id=' . $id);
    }

    /** Neues Provisionierungs-Passwort für ein Telefon. */
    public function newSecret(Request $request, User $user): Response
    {
        if (!$this->phones->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $id = (int) $request->input('id');
        $phone = $this->phones->find($id);
        if ($phone === null) {
            return Response::redirect('/phones');
        }
        $this->provisioning->regenerateSecret($id);
        $this->log($user, $request, 'phone.secret_regenerated', 'phone', (string) $id, []);
        $notice = t(
            'Neuer Zugang erzeugt. Das Telefon muss sich einmal über den Erstzugang oder den '
                . 'Hersteller-Dienst neu melden.',
        );
        if ($this->redirector->configured((string) $phone['vendor'])) {
            $this->redirector->register($id);
        }
        $this->modules->setFlash($notice);

        return Response::redirect('/phones/config?id=' . $id);
    }

    public function dismissDiscovery(Request $request, User $user): Response
    {
        if (!$this->phones->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $this->provisioning->dismissDiscovery($request->input('mac'));
        $this->modules->setFlash(t('Aus der Liste entfernt.'));

        return Response::redirect('/phones');
    }

    /**
     * @param array<string, mixed> $details
     */
    private function log(User $user, Request $request, string $action, string $type, string $id, array $details): void
    {
        $this->audit->log($user->id, $user->username, $action, $type, $id, $details, $request->clientIp());
    }
}
