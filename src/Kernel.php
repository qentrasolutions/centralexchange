<?php

declare(strict_types=1);

namespace CentralExchange;

use CentralExchange\Audit\AuditLogger;
use CentralExchange\Auth\AuthService;
use CentralExchange\Auth\LoginThrottle;
use CentralExchange\Auth\TwoFactorService;
use CentralExchange\Auth\User;
use CentralExchange\Auth\UserRepository;
use CentralExchange\Controller\AccountController;
use CentralExchange\Controller\AuthController;
use CentralExchange\Controller\DashboardController;
use CentralExchange\Controller\PlaceholderController;
use CentralExchange\Controller\SettingsController;
use CentralExchange\Dashboard\DashboardService;
use CentralExchange\Dashboard\SystemMetrics;
use CentralExchange\Event\EventLog;
use CentralExchange\Http\Csrf;
use CentralExchange\Http\Request;
use CentralExchange\Http\Response;
use CentralExchange\Http\Router;
use CentralExchange\Http\SecurityHeaders;
use CentralExchange\Http\Session;
use CentralExchange\Navigation\AdminNavigation;
use CentralExchange\Pbx\NullEngine;
use CentralExchange\Pbx\PbxEngine;
use CentralExchange\Security\SecretBox;
use CentralExchange\Settings\SettingsRepository;
use CentralExchange\View\View;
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
    ) {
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
        $this->view->share('appName', (string) ($config['app_name'] ?? 'CentralExchange'));
        $this->view->share('navigation', AdminNavigation::items());

        $dashboard = new DashboardController(
            new DashboardService($pdo, $metrics ?? new SystemMetrics(), $engine ?? new NullEngine(), $events),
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
            (string) ($config['app_name'] ?? 'CentralExchange'),
        );
        $settings = new SettingsController($this->twoFactor, $audit, $this->view);

        $this->router = new Router();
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

        foreach (AdminNavigation::items() as $item) {
            if (!$item['ready']) {
                $this->router->get($item['path'], $this->admin(
                    static fn (Request $r, User $u): Response => $placeholder->show($r),
                ));
            }
        }
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->router->dispatch($request);
        } catch (Throwable $e) {
            error_log('[CentralExchange] ' . $e);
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
