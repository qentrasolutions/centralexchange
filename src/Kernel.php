<?php

declare(strict_types=1);

namespace CENX;

use Cenx\Audit\AuditLogger;
use Cenx\Auth\AuthService;
use Cenx\Auth\LoginThrottle;
use Cenx\Auth\TwoFactorService;
use Cenx\Auth\User;
use Cenx\Auth\UserRepository;
use Cenx\Controller\AccountController;
use Cenx\Controller\AuthController;
use Cenx\Controller\BackupController;
use Cenx\Backup\BackupFactory;
use Cenx\Controller\CertificateController;
use Cenx\Controller\DashboardController;
use Cenx\Controller\NetworkController;
use Cenx\Controller\PlaceholderController;
use Cenx\Controller\SettingsController;
use Cenx\Dashboard\DashboardService;
use Cenx\Dashboard\SystemMetrics;
use Cenx\Event\EventLog;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Http\Router;
use Cenx\Http\SecurityHeaders;
use Cenx\Http\Session;
use Cenx\Installer\InstallerController;
use Cenx\Installer\InstallState;
use Cenx\Installer\SystemCheck;
use Cenx\Asterisk\AsteriskFactory;
use Cenx\Navigation\AdminNavigation;
use Cenx\Pbx\NullEngine;
use Cenx\Pbx\PbxEngine;
use Cenx\Security\SecretBox;
use Cenx\Settings\SettingsRepository;
use Cenx\System\SudoRunner;
use Cenx\System\SystemRunner;
use Cenx\View\View;
use PDO;
use Throwable;

/**
 * Verdrahtet alle Dienste von Hand. Bewusst ohne DI-Container: bei der
 * aktuellen Größe ist das übersichtlicher und hat keine Abhängigkeiten.
 */
final class Kernel
{
    /** Pfade, die ein Konto mit ausstehender Pflicht-Einrichtung des zweiten Faktors öffnen darf. */
    private const ENROLLMENT_PATHS = ['/account', '/account/two-factor/enable', '/logout'];

    private readonly Router $router;
    private readonly AuthService $auth;
    private readonly TwoFactorService $twoFactor;
    private bool $installerActive = false;
    private readonly Csrf $csrf;
    private readonly View $view;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        PDO $pdo,
        Session $session,
        ?PbxEngine $engine = null,
        ?SystemMetrics $metrics = null,
        ?InstallState $install = null,
        ?SystemRunner $system = null,
    ) {
        $engine ??= new NullEngine();
        $install ??= new InstallState((string) ($config['var_dir'] ?? dirname(__DIR__) . '/var'));
        $audit = new AuditLogger($pdo);
        $events = new EventLog($pdo);
        $this->csrf = new Csrf($session);
        $this->twoFactor = new TwoFactorService(
            $pdo,
            new SecretBox((string) ($config['app_key'] ?? '')),
            new SettingsRepository($pdo),
        );
        $this->auth = new AuthService(
            new UserRepository($pdo),
            new LoginThrottle($pdo),
            $audit,
            $session,
            $this->twoFactor,
        );
        $this->view = new View(dirname(__DIR__) . '/templates');
        $this->view->share('csrfToken', fn (): string => $this->csrf->token());
        $this->view->share('appName', (string) ($config['app_name'] ?? 'CENX'));
        $this->view->share('navigation', AdminNavigation::items());
        $this->router = new Router();

        if ($install->isPending()) {
            $this->registerInstaller($install, $pdo, $session, $engine);

            return;
        }

        $dashboard = new DashboardController(
            new DashboardService($pdo, $metrics ?? new SystemMetrics(), $engine, $events),
            $events,
            $audit,
            $session,
            $this->view,
        );
        $authController = new AuthController($this->auth, $this->csrf, $this->view);
        $placeholder = new PlaceholderController($this->view);
        $account = new AccountController(
            $this->auth,
            $this->twoFactor,
            $audit,
            $session,
            $this->view,
            (string) ($config['app_name'] ?? 'CENX'),
        );
        $settings = new SettingsController($this->twoFactor, $audit, $this->view);
        $system ??= new SudoRunner((string) ($config['system_helper'] ?? SudoRunner::DEFAULT_HELPER));
        $network = new NetworkController(
            new SettingsRepository($pdo),
            AsteriskFactory::configurator($config, $pdo, $engine),
            $system,
            $audit,
            $this->view,
        );
        $certificate = new CertificateController(
            new SettingsRepository($pdo),
            $system,
            $audit,
            $this->view,
            (string) ($config['tls_dir'] ?? AsteriskFactory::DEFAULT_TLS_DIR) . '/fullchain.pem',
            ($config['dns_lookup'] ?? true) ? null : static fn (string $domain): array => [],
        );

        $this->router->get('/login', $authController->showLogin(...));
        $this->router->post('/login', $authController->login(...));
        $this->router->get('/login/two-factor', $authController->showSecondFactor(...));
        $this->router->post('/login/two-factor', $authController->secondFactor(...));
        $this->router->post('/logout', $authController->logout(...));
        $this->router->get('/', $this->admin($dashboard->show(...)));
        $this->router->get('/api/dashboard', $this->admin($dashboard->api(...)));
        $this->router->post('/events/clear', $this->admin($dashboard->clearEvents(...)));
        $this->router->get('/account', $this->admin(
            static fn (Request $r, User $u): Response => $account->show($r, $u),
        ));
        $this->router->post('/account/two-factor/enable', $this->admin($account->enable(...)));
        $this->router->post('/account/two-factor/disable', $this->admin($account->disable(...)));
        $this->router->post('/account/two-factor/recovery-codes', $this->admin($account->regenerateCodes(...)));
        $this->router->get('/settings', $this->admin(
            static fn (Request $r, User $u): Response => $settings->show($r, $u),
        ));
        $this->router->post('/settings/security', $this->admin($settings->saveSecurity(...)));
        $this->router->get('/settings/network', $this->admin(
            static fn (Request $r, User $u): Response => $network->show($r, $u),
        ));
        $this->router->post('/settings/network', $this->admin($network->save(...)));
        $this->router->get('/settings/certificate', $this->admin(
            static fn (Request $r, User $u): Response => $certificate->show($r, $u),
        ));
        $this->router->post('/settings/certificate', $this->admin($certificate->save(...)));
        $this->registerBackup(
            new BackupController(new BackupFactory($config, $pdo, dirname(__DIR__)), $audit, $this->view),
        );

        foreach (AdminNavigation::items() as $item) {
            if (!$item['ready']) {
                $this->router->get($item['path'], $this->admin(
                    static fn (Request $r, User $u): Response => $placeholder->show($r),
                ));
            }
        }
    }

    private function registerBackup(BackupController $backup): void
    {
        $this->router->get('/backup', $this->admin(
            static fn (Request $r, User $u): Response => $backup->show($r, $u),
        ));
        $this->router->get('/backup/status', $this->admin($backup->status(...)));
        $this->router->post('/backup/run', $this->admin($backup->run(...)));
        $this->router->get('/backup/download', $this->admin($backup->download(...)));
        $this->router->post('/backup/delete', $this->admin($backup->delete(...)));
        $this->router->get('/backup/restore', $this->admin(
            static fn (Request $r, User $u): Response => $backup->confirmRestore($r, $u),
        ));
        $this->router->post('/backup/restore', $this->admin($backup->restore(...)));
        $this->router->post('/backup/upload', $this->admin($backup->upload(...)));
        $this->router->post('/backup/schedule', $this->admin($backup->saveSchedule(...)));
        $this->router->post('/backup/passphrase', $this->admin($backup->savePassphrase(...)));
        $this->router->get('/backup/targets/edit', $this->admin(
            static fn (Request $r, User $u): Response => $backup->editTarget($r, $u),
        ));
        $this->router->post('/backup/targets/save', $this->admin($backup->saveTarget(...)));
        $this->router->post('/backup/targets/delete', $this->admin($backup->deleteTarget(...)));
        $this->router->post('/backup/targets/test', $this->admin($backup->testTarget(...)));
    }

    /**
     * Solange die Ersteinrichtung läuft, gibt es nur den Installer.
     */
    private function registerInstaller(InstallState $install, PDO $pdo, Session $session, PbxEngine $engine): void
    {
        $installer = new InstallerController(
            $install,
            new SystemCheck($this->config, $pdo, $engine),
            $pdo,
            $session,
            $this->csrf,
            $this->view,
            AsteriskFactory::configurator($this->config, $pdo, $engine),
            dirname(__DIR__) . '/database/migrations',
        );

        $this->router->get('/install', $installer->show(...));
        $this->router->post('/install/token', $installer->token(...));
        $this->router->post('/install/check', $installer->check(...));
        $this->router->post('/install/admin', $installer->admin(...));
        $this->router->post('/install/telephony', $installer->telephony(...));
        $this->router->post('/install/trunk', $installer->trunk(...));
        $this->router->post('/install/finish', $installer->finish(...));
        $this->installerActive = true;
    }

    public function handle(Request $request): Response
    {
        if ($this->installerActive && !str_starts_with($request->path, '/install')) {
            return SecurityHeaders::apply(Response::redirect('/install'), $request->isHttps());
        }

        try {
            $response = $this->router->dispatch($request);
        } catch (Throwable $e) {
            error_log('[CENX] ' . $e);
            $message = !empty($this->config['debug']) ? (string) $e : 'Interner Fehler. Details stehen im Server-Log.';
            $response = new Response($message, 500, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return SecurityHeaders::apply($response, $request->isHttps());
    }

    /**
     * Schützt eine Route: nur angemeldete Konten mit Admin-Rolle, bei POST
     * zusätzlich gültiges CSRF-Token.
     *
     * @param callable(Request, User): Response $handler
     * @return callable(Request): Response
     */
    private function admin(callable $handler): callable
    {
        return function (Request $request) use ($handler): Response {
            $user = $this->auth->user();
            if ($user === null || !$user->role->canAccessAdmin()) {
                return $request->wantsJson()
                    ? Response::json(['error' => 'unauthenticated'], 401)
                    : Response::redirect('/login');
            }

            if ($request->method === 'POST') {
                $token = $request->input('_csrf') ?: ($request->header('X-CSRF-Token') ?? '');
                if (!$this->csrf->isValid($token)) {
                    return new Response('Ungültiges Formular-Token', 400, [
                        'Content-Type' => 'text/plain; charset=utf-8',
                    ]);
                }
            }

            if (!in_array($request->path, self::ENROLLMENT_PATHS, true) && $this->twoFactor->mustEnroll($user)) {
                return Response::redirect('/account');
            }

            $this->view->share('currentUser', $user);
            $this->view->share('currentPath', $request->path);

            return $handler($request, $user);
        };
    }
}
