<?php

declare(strict_types=1);

namespace TX9;

use Tx9\Audit\AuditLogger;
use Tx9\Controller\QueueLiveController;
use Tx9\Telephony\QueueCallbacks;
use Tx9\Auth\AuthService;
use Tx9\Auth\LoginThrottle;
use Tx9\Auth\TwoFactorService;
use Tx9\Auth\User;
use Tx9\Auth\UserProfile;
use Tx9\Auth\UserRepository;
use Tx9\Controller\AccountController;
use Tx9\Controller\AuthController;
use Tx9\Controller\BackupController;
use Tx9\Controller\CallRestrictionsController;
use Tx9\Backup\BackupFactory;
use Tx9\Backup\Target\HttpClient;
use Tx9\Controller\CertificateController;
use Tx9\Controller\DashboardController;
use Tx9\Controller\ColorSchemeController;
use Tx9\Controller\DesignController;
use Tx9\Controller\CodecsController;
use Tx9\Controller\FeatureCodesController;
use Tx9\Controller\ThreeCxImportController;
use Tx9\Import\ThreeCx\Importer;
use Tx9\Import\ThreeCx\PendingImport;
use Tx9\Controller\FirewallCheckController;
use Tx9\Controller\NetworkController;
use Tx9\Controller\MeshController;
use Tx9\Mesh\CurlTransport;
use Tx9\Mesh\MeshService;
use Tx9\Mesh\MeshTransport;
use Tx9\Controller\BrandingController;
use Tx9\Controller\ModuleController;
use Tx9\Controller\PhoneProvisioningController;
use Tx9\Controller\ReportsController;
use Tx9\Controller\TelephonyController;
use Tx9\Controller\SettingsController;
use Tx9\Controller\MeetingSettingsController;
use Tx9\Controller\MailSettingsController;
use Tx9\Mail\MailQueue;
use Tx9\Meet\JitsiSettings;
use Tx9\Meet\MeetController;
use Tx9\Meet\Meetings;
use Tx9\Dashboard\DashboardLayout;
use Tx9\Dashboard\DashboardService;
use Tx9\Dashboard\SystemMetrics;
use Tx9\Event\EventLog;
use Tx9\Http\Csrf;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Http\Router;
use Tx9\Http\SecurityHeaders;
use Tx9\I18n\Translator;
use Tx9\Http\Session;
use Tx9\Installer\InstallerController;
use Tx9\Installer\InstallState;
use Tx9\Installer\SystemCheck;
use Tx9\Admin\Modules\BlockedNumbersModule;
use Tx9\Admin\Modules\CallRestrictionsModule;
use Tx9\Admin\Modules\ConferenceRoomsModule;
use Tx9\Admin\Modules\ContactsModule;
use Tx9\Admin\Modules\ExtensionsModule;
use Tx9\Admin\Modules\ChatGroupsModule;
use Tx9\Admin\Modules\GroupsModule;
use Tx9\Admin\Modules\InboundRulesModule;
use Tx9\Admin\Modules\IvrModule;
use Tx9\Admin\Modules\OutboundRulesModule;
use Tx9\Admin\Modules\EmergencyNumbersModule;
use Tx9\Admin\Modules\PagingModule;
use Tx9\Admin\Modules\ParkingLotsModule;
use Tx9\Admin\Modules\PhonesModule;
use Tx9\Admin\Modules\PromptsModule;
use Tx9\Admin\Modules\QueuesModule;
use Tx9\Admin\Modules\RingGroupsModule;
use Tx9\Admin\Modules\SchedulesModule;
use Tx9\Admin\Modules\SiteLinksModule;
use Tx9\Admin\Modules\TrunksModule;
use Tx9\Admin\Modules\UsersModule;
use Tx9\Asterisk\AsteriskConfigurator;
use Tx9\Asterisk\AsteriskFactory;
use Tx9\Branding\Branding;
use Tx9\Branding\Logo;
use Tx9\Provisioning\AddressBook;
use Tx9\Provisioning\Provisioning;
use Tx9\Provisioning\Redirect\RedirectSettings;
use Tx9\Provisioning\Redirect\Redirector;
use Tx9\Navigation\AdminNavigation;
use Tx9\Navigation\QuickSearch;
use Tx9\Network\DnsLookupResult;
use Tx9\Network\DnsResolver;
use Tx9\Network\Firewall\FirewallCheck;
use Tx9\Pbx\NullEngine;
use Tx9\Pbx\PbxEngine;
use Tx9\Security\SecretBox;
use Tx9\Settings\SettingsRepository;
use Tx9\System\SudoRunner;
use Tx9\System\SystemRunner;
use Tx9\Telephony\AudioFile;
use Tx9\Telephony\MobileDevices;
use Tx9\Telephony\PromptInbox;
use Tx9\View\ColorScheme;
use Tx9\View\UiDesign;
use Tx9\View\UiTheme;
use Tx9\View\View;
use Tx9\Webclient\CallHistory;
use Tx9\Webclient\Chat;
use Tx9\Webclient\ChatController;
use Tx9\Webclient\ConferenceController;
use Tx9\Webclient\ContactBook;
use Tx9\Webclient\Presence;
use Tx9\Webclient\CardDavController;
use Tx9\Webclient\MobileController;
use Tx9\Webclient\Team;
use Tx9\Webclient\Voicemail;
use Tx9\Webclient\WebclientController;
use Tx9\Webclient\FaxController as WebclientFaxController;
use Tx9\Controller\FaxController;
use Tx9\Admin\Modules\FaxBoxesModule;
use Tx9\Fax\FaxConverter;
use Tx9\Fax\FaxService;
use Tx9\Fax\GhostscriptConverter;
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
    private readonly Translator $translator;
    private readonly SettingsRepository $settings;
    private readonly Branding $branding;
    private readonly UiDesign $designs;
    private readonly ColorScheme $colorScheme;
    private JitsiSettings $jitsi;
    private MeetController $meet;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        PDO $pdo,
        private readonly Session $session,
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
        $this->translator = new Translator(dirname(__DIR__) . '/lang');
        Translator::setCurrent($this->translator);
        $this->settings = new SettingsRepository($pdo);
        $this->view = new View(dirname(__DIR__) . '/templates');
        $this->view->share('translator', $this->translator);
        $this->view->share('csrfToken', fn (): string => $this->csrf->token());
        $this->view->share('navigation', AdminNavigation::items());
        $branding = $this->branding = new Branding($pdo, $this->settings, (string) ($config['app_name'] ?? 'TX9'));
        $logo = $branding->image(Logo::LOGO);
        $this->view->share('logoVersion', $logo->version());
        $brandingView = $branding->view();
        $this->view->share('branding', $brandingView);
        // Name aus Einstellungen > Logo und Kopfleiste, sonst aus der Konfiguration
        $this->view->share('appName', $brandingView['title']);
        $this->designs = new UiDesign($pdo);
        $this->view->share('uiDesign', UiDesign::CLASSIC);
        $this->view->share('uiTheme', null);
        $this->view->share('themeVersion', null);
        $this->colorScheme = new ColorScheme($this->settings);
        $this->router = new Router();

        if ($install->isPending()) {
            $this->registerInstaller($install, $pdo, $session, $engine);

            return;
        }

        $configurator = AsteriskFactory::configurator($config, $pdo, $engine);
        $dashboard = new DashboardController(
            new DashboardService(
                $pdo,
                $metrics ?? new SystemMetrics(),
                $engine,
                $events,
                null,
                static fn (): bool => $configurator->tlsAvailable(),
            ),
            $events,
            $audit,
            $session,
            $this->view,
            new DashboardLayout($pdo),
        );
        $authController = new AuthController($this->auth, $this->csrf, $this->view);
        $account = new AccountController(
            $this->auth,
            $this->twoFactor,
            $audit,
            $session,
            $this->view,
            (string) ($config['app_name'] ?? 'TX9'),
        );
        $settings = new SettingsController(
            $this->twoFactor,
            $audit,
            $this->view,
            new SettingsRepository($pdo),
            $configurator,
        );
        $system ??= new SudoRunner((string) ($config['system_helper'] ?? SudoRunner::DEFAULT_HELPER));
        $network = new NetworkController(
            new SettingsRepository($pdo),
            $configurator,
            $system,
            $audit,
            $this->view,
        );
        $featureCodes = new FeatureCodesController(new SettingsRepository($pdo), $configurator, $audit, $this->view);
        $codecs = new CodecsController($pdo, new SettingsRepository($pdo), $configurator, $engine, $audit, $this->view);
        $certificate = new CertificateController(
            new SettingsRepository($pdo),
            $system,
            $audit,
            $this->view,
            (string) ($config['tls_dir'] ?? AsteriskFactory::DEFAULT_TLS_DIR) . '/fullchain.pem',
            ($config['dns_lookup'] ?? true) ? null : static fn (string $d): DnsLookupResult => DnsLookupResult::none(),
        );

        $this->router->get('/login', $authController->showLogin(...));
        $this->router->post('/login', $authController->login(...));
        $this->router->get('/login/two-factor', $authController->showSecondFactor(...));
        $this->router->post('/login/two-factor', $authController->secondFactor(...));
        $this->router->post('/logout', $authController->logout(...));
        $this->router->get('/', $this->admin($dashboard->show(...)));
        $this->router->get('/api/dashboard', $this->admin($dashboard->api(...)));
        $this->router->post('/api/dashboard/layout', $this->admin($dashboard->saveLayout(...)));
        $this->router->post('/events/clear', $this->admin($dashboard->clearEvents(...)));
        $this->router->get('/account', $this->admin(
            static fn (Request $r, User $u): Response => $account->show($r, $u),
        ));
        $this->router->post('/account/two-factor/enable', $this->admin($account->enable(...)));
        $this->router->post('/account/two-factor/disable', $this->admin($account->disable(...)));
        $this->router->post('/account/two-factor/recovery-codes', $this->admin($account->regenerateCodes(...)));
        $design = new DesignController($this->designs);
        $this->router->post('/account/design', $this->admin($design->save(...)));
        $this->router->post('/app/api/design', $this->webclient($design->api(...), true));
        $colors = new ColorSchemeController($this->colorScheme, $audit, $this->view, $branding);
        $this->router->get('/theme.css', $colors->stylesheet(...));
        $this->router->post('/account/theme', $this->admin(
            static fn (Request $r, User $u): Response => $colors->theme($r),
        ));
        $this->router->get('/settings/colors', $this->admin(
            static fn (Request $r, User $u): Response => $colors->show($r, $u),
        ));
        $this->router->post('/settings/colors', $this->admin($colors->save(...)));
        $this->router->get('/settings', $this->admin(
            static fn (Request $r, User $u): Response => $settings->show($r, $u),
        ));
        $this->router->post('/settings/security', $this->admin($settings->saveSecurity(...)));
        $this->router->post('/settings/prompts', $this->admin($settings->savePrompts(...)));
        $brandingController = new BrandingController($branding, $audit, $this->view, dirname(__DIR__) . '/public');
        foreach (['logo', 'logo-light', 'icon'] as $image) {
            $this->router->get(
                '/branding/' . $image,
                static fn (Request $r): Response => $brandingController->show($r, $image),
            );
        }
        $this->router->get('/settings/branding', $this->admin(
            static fn (Request $r, User $u): Response => $brandingController->page($r, $u),
        ));
        $this->router->post('/settings/branding', $this->admin($brandingController->save(...)));
        $this->router->post('/settings/logo', $this->admin($brandingController->upload(...)));
        $this->router->post('/settings/logo/transparent', $this->admin($brandingController->transparent(...)));
        $this->router->post('/settings/logo/delete', $this->admin($brandingController->remove(...)));
        $this->router->get('/settings/feature-codes', $this->admin(
            static fn (Request $r, User $u): Response => $featureCodes->show($r, $u),
        ));
        $this->router->post('/settings/feature-codes', $this->admin($featureCodes->save(...)));
        $wakeupSettings = new \Tx9\Controller\WakeupSettingsController(
            $pdo,
            new SettingsRepository($pdo),
            $configurator,
            $audit,
            $this->view,
        );
        $this->router->get('/settings/wakeup', $this->admin(
            static fn (Request $r, User $u): Response => $wakeupSettings->show($r, $u),
        ));
        $this->router->post('/settings/wakeup', $this->admin($wakeupSettings->save(...)));
        $this->router->get('/settings/codecs', $this->admin(
            static fn (Request $r, User $u): Response => $codecs->show($r, $u),
        ));
        $this->router->post('/settings/codecs', $this->admin($codecs->save(...)));
        $this->router->get('/settings/network', $this->admin(
            static fn (Request $r, User $u): Response => $network->show($r, $u),
        ));
        $this->router->post('/settings/network', $this->admin($network->save(...)));
        $firewallCheck = new FirewallCheckController(
            new SettingsRepository($pdo),
            self::secretBox($config),
            static fn (): FirewallCheck => new FirewallCheck(
                (string) ($config['acme_dir'] ?? '/var/lib/tx9/acme'),
                (string) ($config['tls_dir'] ?? AsteriskFactory::DEFAULT_TLS_DIR) . '/fullchain.pem',
                // Öffentlicher DNS wie bei Let's Encrypt: Der Router löst den eigenen Namen oft intern auf
                resolveDomain: ($config['dns_lookup'] ?? true)
                    ? static fn (string $domain): array => (new DnsResolver())->lookup($domain)->addresses
                    : static fn (string $domain): array => [],
            ),
            $audit,
            $this->view,
            dirname(__DIR__) . '/bin/tx9-firewall-probe',
        );
        $this->router->get('/settings/firewall-check', $this->admin(
            static fn (Request $r, User $u): Response => $firewallCheck->show($r, $u),
        ));
        $this->router->post('/settings/firewall-check', $this->admin($firewallCheck->save(...)));
        $this->router->post('/settings/firewall-check/run', $this->admin($firewallCheck->run(...)));
        $this->router->get('/settings/firewall-check/probe', $this->admin($firewallCheck->probeScript(...)));
        $this->router->get('/settings/certificate', $this->admin(
            static fn (Request $r, User $u): Response => $certificate->show($r, $u),
        ));
        $this->router->post('/settings/certificate', $this->admin($certificate->save(...)));
        $box = self::secretBox($config);
        $meetingSettings = new MeetingSettingsController(
            $config,
            new SettingsRepository($pdo),
            $box,
            $system,
            $audit,
            $this->view,
        );
        $this->router->get('/settings/meetings', $this->admin(
            static fn (Request $r, User $u): Response => $meetingSettings->show($r, $u),
        ));
        $this->router->post('/settings/meetings', $this->admin($meetingSettings->save(...)));
        $mailSettings = new MailSettingsController(
            new SettingsRepository($pdo),
            $box,
            new MailQueue(AsteriskFactory::mailSpool($config)),
            $configurator,
            $audit,
            $this->view,
            $config['mail_transport'] ?? null,
        );
        $this->router->get('/settings/mail', $this->admin(
            static fn (Request $r, User $u): Response => $mailSettings->show($r, $u),
        ));
        $this->router->post('/settings/mail', $this->admin($mailSettings->save(...)));
        $this->jitsi = JitsiSettings::load($config, new SettingsRepository($pdo), $box);
        $this->meet = new MeetController(
            $this->jitsi,
            new Meetings($pdo),
            $this->auth,
            $this->csrf,
            $this->view,
            $audit,
            $logo,
        );
        $this->router->get('/meet/branding', $this->meet->branding(...));
        $this->router->post('/meet/join', $this->meet->guestJoin(...));
        $this->router->prefix('/meet/', $this->meet->invitation(...));
        $this->registerBackup(
            new BackupController(new BackupFactory($config, $pdo, dirname(__DIR__)), $audit, $this->view),
        );
        $threeCx = new ThreeCxImportController(
            new PendingImport((string) ($config['var_dir'] ?? dirname(__DIR__) . '/var') . '/import-3cx'),
            new Importer($pdo, new SettingsRepository($pdo)),
            $configurator,
            $audit,
            $this->view,
        );
        $this->router->get('/backup/import-3cx', $this->admin(
            static fn (Request $r, User $u): Response => $threeCx->show($r, $u),
        ));
        $this->router->get('/backup/import-3cx/report', $this->admin($threeCx->report(...)));
        $this->router->post('/backup/import-3cx/upload', $this->admin($threeCx->upload(...)));
        $this->router->post('/backup/import-3cx/apply', $this->admin($threeCx->apply(...)));
        $this->router->post('/backup/import-3cx/discard', $this->admin($threeCx->discard(...)));
        $this->registerTelephony($pdo, $engine, $configurator, $audit, $events, $box);
        $this->registerWebclient($pdo, $engine, $configurator, $audit);
    }

    /**
     * Benutzer-Webclient (Abschnitt 5.12) unter /app: Seiten und JSON-Schnittstelle.
     */
    private function registerWebclient(
        PDO $pdo,
        PbxEngine $engine,
        AsteriskConfigurator $configurator,
        AuditLogger $audit,
    ): void {
        $settings = new SettingsRepository($pdo);
        $varDir = (string) ($this->config['var_dir'] ?? dirname(__DIR__) . '/var');
        $chat = new Chat($pdo);
        $app = new WebclientController(
            $pdo,
            $this->auth,
            $this->csrf,
            $this->view,
            $engine,
            $configurator,
            $audit,
            $settings,
            new Presence($pdo, $engine),
            new Team($pdo, $engine, $varDir . '/cache/extension-states.json'),
            new CallHistory($pdo),
            new ContactBook($pdo),
            new Voicemail(
                (string) ($this->config['asterisk']['voicemail_dir'] ?? '/var/spool/asterisk/voicemail'),
                $engine,
            ),
            $chat,
            $this->config,
            $this->branding,
        );
        $page = fn (callable $handler): callable => $this->webclient($handler, false);
        $api = fn (callable $handler): callable => $this->webclient($handler, true);

        $this->router->get('/app/login', $app->showLogin(...));
        $this->router->post('/app/login', $app->login(...));
        $this->router->get('/app/login/two-factor', $app->showSecondFactor(...));
        $this->router->post('/app/login/two-factor', $app->secondFactor(...));
        $this->router->post('/app/logout', $app->logout(...));
        $this->router->get('/app/manifest.webmanifest', $app->manifest(...));
        $this->router->get('/app', $page(
            fn (Request $r, User $u): Response => $this->allowJitsi($app->app($r, $u)),
        ));
        $this->router->get('/app/avatar', $page($app->avatar(...)));
        $this->router->get('/app/voicemail/audio', $page($app->voicemailAudio(...)));
        $this->router->get('/app/api/bootstrap', $api($app->bootstrap(...)));
        $this->router->get('/app/api/team', $api($app->team(...)));
        $this->router->post('/app/api/presence', $api($app->setPresence(...)));
        $this->router->post('/app/api/favorite', $api($app->favorite(...)));
        $this->router->get('/app/api/calls', $api($app->callLog(...)));
        $this->router->post('/app/api/calls/seen', $api($app->callsSeen(...)));
        $this->router->post('/app/api/dial', $api($app->dialViaPhone(...)));
        $this->router->get('/app/api/contacts', $api($app->contactList(...)));
        $this->router->post('/app/api/contacts/save', $api($app->contactSave(...)));
        $this->router->post('/app/api/contacts/delete', $api($app->contactDelete(...)));
        $this->router->get('/app/api/voicemail', $api($app->voicemailList(...)));
        $this->router->post('/app/api/voicemail/delete', $api($app->voicemailDelete(...)));
        $this->router->post('/app/api/voicemail/heard', $api($app->voicemailHeard(...)));
        $this->router->get('/app/api/queues', $api($app->queues(...)));
        $this->router->post('/app/api/queues/login', $api($app->queueLogin(...)));
        $this->router->post('/app/api/queues/pause', $api($app->queuePause(...)));
        $this->router->post('/app/api/forwarding', $api($app->saveForwarding(...)));
        $this->router->post('/app/api/followme', $api($app->saveFollowMe(...)));
        $this->router->post('/app/api/notifications', $api($app->saveNotifications(...)));
        // Audio-Konferenzräume
        $conferences = new ConferenceController($pdo, $engine, $audit);
        $this->router->get('/app/api/conferences', $api($conferences->list(...)));
        $this->router->post('/app/api/conferences/action', $api($conferences->action(...)));
        $this->router->post('/app/api/conferences/invite', $api($conferences->invite(...)));
        // Interner Chat
        $chats = new ChatController(
            $chat,
            $this->session,
            (int) ($this->config['webclient']['chat_poll_seconds'] ?? ChatController::MAX_WAIT),
        );
        $this->router->get('/app/api/chat', $api($chats->index(...)));
        $this->router->get('/app/api/chat/messages', $api($chats->messages(...)));
        $this->router->get('/app/api/chat/poll', $api($chats->poll(...)));
        $this->router->post('/app/api/chat/send', $api($chats->send(...)));
        $this->router->post('/app/api/chat/direct', $api($chats->direct(...)));
        $this->router->post('/app/api/chat/group', $api($chats->group(...)));
        $this->router->post('/app/api/chat/rename', $api($chats->rename(...)));
        $this->router->post('/app/api/chat/members', $api($chats->addMembers(...)));
        $this->router->post('/app/api/chat/leave', $api($chats->leave(...)));
        $this->router->post('/app/api/chat/read', $api($chats->read(...)));
        $this->router->post('/app/api/chat/mute', $api($chats->mute(...)));
        // Fax: Faxe der eigenen Boxen, PDF als Fax senden
        $faxes = new WebclientFaxController($this->faxService($pdo, $engine, $configurator), $audit);
        $this->router->get('/app/api/fax', $api($faxes->list(...)));
        $this->router->post('/app/api/fax/send', $api($faxes->send(...)));
        $this->router->post('/app/api/fax/action', $api($faxes->action(...)));
        $this->router->get('/app/fax/file', $page($faxes->file(...)));
        // Empfang: Vermittlungsplatz und Weckrufe (Rolle Empfang, System- und Telefonie-Admins)
        $reception = new \Tx9\Webclient\ReceptionController(
            $pdo,
            new \Tx9\Reception\Switchboard($pdo, $engine),
            new \Tx9\Reception\WakeupCalls($pdo, $engine),
            $settings,
            $audit,
            ($this->config['clock'] ?? null) instanceof \Closure ? $this->config['clock'] : null,
        );
        $this->router->get('/app/api/reception', $api($reception->state(...)));
        $this->router->post('/app/api/reception/action', $api($reception->action(...)));
        $this->router->post('/app/api/wakeup/save', $api($reception->saveWakeup(...)));
        $this->router->post('/app/api/wakeup/action', $api($reception->wakeupAction(...)));
        // Videokonferenzen (Jitsi Meet)
        $this->router->get('/app/api/meetings', $api($this->meet->list(...)));
        $this->router->post('/app/api/meetings/create', $api($this->meet->create(...)));
        $this->router->post('/app/api/meetings/delete', $api($this->meet->delete(...)));
        $this->router->post('/app/api/meetings/link', $api($this->meet->renewLink(...)));
        $this->router->post('/app/api/meetings/join', $api($this->meet->join(...)));
    }

    /**
     * Schützt eine Route des Webclients: jedes angemeldete, aktive Konto, egal
     * welche Rolle; bei POST zusätzlich gültiges CSRF-Token.
     *
     * @param callable(Request, User): Response $handler
     * @return callable(Request): Response
     */
    private function webclient(callable $handler, bool $json): callable
    {
        return function (Request $request) use ($handler, $json): Response {
            if ($this->settings->get('webclient_enabled', '1') !== '1') {
                return new Response(t('Der Webclient ist abgeschaltet.'), 404, [
                    'Content-Type' => 'text/plain; charset=utf-8',
                ]);
            }
            $user = $this->auth->user();
            if ($user === null) {
                return $json
                    ? Response::json(['error' => 'unauthenticated'], 401)
                    : Response::redirect('/app/login');
            }
            if ($request->method === 'POST') {
                $token = $request->input('_csrf') ?: ($request->header('X-CSRF-Token') ?? '');
                if (!$this->csrf->isValid($token)) {
                    return Response::json(['error' => t('Die Sitzung ist abgelaufen. Bitte neu laden.')], 400);
                }
            }
            $this->view->share('currentUser', $user);
            if (!$json) {
                $this->view->share('uiDesign', $this->designs->forUser($user->id));
            }

            return $handler($request, $user);
        };
    }

    /**
     * Verwaltung der Telefonanlage (F-ADM-01 ff.), Anrufliste, Berichte,
     * Aufzeichnungen und Provisionierung der Tischtelefone.
     */
    private function registerTelephony(
        PDO $pdo,
        PbxEngine $engine,
        AsteriskConfigurator $configurator,
        AuditLogger $audit,
        EventLog $events,
        ?SecretBox $box,
    ): void {
        $settings = new SettingsRepository($pdo);
        $provisioning = new Provisioning($pdo, $settings, $events);
        $redirector = new Redirector(
            $pdo,
            $provisioning,
            RedirectSettings::fromSettings($settings->all(), $box),
            // Tests reichen einen eigenen HTTP-Client herein
            ($this->config['provisioning_http'] ?? null) instanceof HttpClient
                ? $this->config['provisioning_http']
                : new HttpClient(),
        );
        $modules = new ModuleController($configurator, $audit, $this->session, $this->view);
        $guard = fn (callable $handler): callable => $this->admin($handler);

        $extensions = new ExtensionsModule($pdo);
        $contacts = new ContactsModule($pdo);
        $phones = new PhonesModule($pdo, $engine, $provisioning, $redirector, $configurator->tlsAvailable(...));
        $prompts = new PromptsModule(
            $pdo,
            new AudioFile(),
            new PromptInbox($pdo, $configurator->promptInboxDirectory()),
        );
        $schedules = new SchedulesModule($pdo, $engine);

        // Sonderseiten vor den allgemeinen Routen, damit nichts überdeckt wird
        $telephony = new TelephonyController(
            $pdo,
            $extensions,
            $contacts,
            $phones,
            $prompts,
            $schedules,
            $provisioning,
            $modules,
            $audit,
            $this->view,
        );
        $this->router->get('/extensions/credentials', $this->admin($telephony->credentials(...)));
        $this->router->post('/extensions/regenerate', $this->admin($telephony->regenerate(...)));
        $this->router->get('/extensions/export', $this->admin($telephony->exportExtensions(...)));
        $this->router->get('/extensions/import', $this->admin($telephony->importForm(...)));
        $this->router->post('/extensions/import', $this->admin($telephony->import(...)));
        $this->router->get('/contacts/export', $this->admin($telephony->exportContacts(...)));
        $this->router->get('/contacts/import', $this->admin($telephony->importForm(...)));
        $this->router->post('/contacts/import', $this->admin($telephony->import(...)));
        $this->router->get('/phones/config', $this->admin($telephony->phoneConfig(...)));
        $phonePages = new PhoneProvisioningController(
            $pdo,
            $phones,
            $provisioning,
            $redirector,
            $settings,
            $box,
            $engine,
            $modules,
            $audit,
            $this->view,
        );
        $this->router->get('/phones/provisioning', $this->admin(
            static fn (Request $r, User $u): Response => $phonePages->show($r, $u),
        ));
        $this->router->post('/phones/provisioning', $this->admin($phonePages->save(...)));
        $this->router->post('/phones/enrollment', $this->admin($phonePages->enrollment(...)));
        $this->router->post('/phones/resync', $this->admin($phonePages->resync(...)));
        $this->router->post('/phones/transport', $this->admin($phonePages->transport(...)));
        $this->router->post('/phones/redirect', $this->admin($phonePages->redirect(...)));
        $this->router->post('/phones/secret', $this->admin($phonePages->newSecret(...)));
        $this->router->post('/phones/discoveries/dismiss', $this->admin($phonePages->dismissDiscovery(...)));
        $this->router->get('/prompts/play', $this->admin($telephony->playPrompt(...)));
        $this->router->post('/prompts/import', $this->admin($telephony->importPhonePrompts(...)));
        $this->router->post('/prompts/default-moh', $this->admin($telephony->saveDefaultMoh(...)));
        $this->router->get('/users/avatar', $this->admin(
            static fn (Request $r, User $u): Response => self::avatar($pdo, (int) $r->query('id')),
        ));
        $this->router->post('/schedules/mode', $this->admin($telephony->scheduleMode(...)));

        $blocked = new BlockedNumbersModule($pdo);
        $restrictions = new CallRestrictionsModule($pdo);
        $restrictionPages = new CallRestrictionsController(
            $pdo,
            $restrictions,
            $blocked,
            $modules,
            $audit,
            $this->view,
        );
        $this->router->get('/call-restrictions/presets', $this->admin($restrictionPages->presets(...)));
        $this->router->post('/call-restrictions/presets', $this->admin($restrictionPages->addPresets(...)));
        $this->router->get('/blocked-numbers/export', $this->admin($restrictionPages->exportBlocked(...)));
        $this->router->get('/blocked-numbers/import', $this->admin($restrictionPages->importBlockedForm(...)));
        $this->router->post('/blocked-numbers/import', $this->admin($restrictionPages->importBlocked(...)));
        $emergency = new EmergencyNumbersModule($pdo);
        // Tischtelefone holen ihre Konfiguration mit eigenem Zugang (HTTP Basic)
        $this->router->prefix('/provision/', $telephony->provision(...));

        // Knotenverbund (M-KNO): Schnittstelle der Knoten und Admin-Seite
        $meshService = new MeshService(
            $pdo,
            $settings,
            $engine,
            $events,
            ($this->config['mesh_transport'] ?? null) instanceof MeshTransport
                ? $this->config['mesh_transport']
                : new CurlTransport(),
            static function () use ($configurator): void {
                $configurator->apply();
            },
            $configurator->tlsAvailable(),
        );
        $meshPages = new MeshController($pdo, $settings, $meshService, $configurator, $audit, $this->view);
        $this->router->post('/mesh/v1/hello', $meshPages->hello(...));
        $this->router->post('/mesh/v1/pull', $meshPages->pull(...));
        $this->router->get('/mesh', $this->admin(
            static fn (Request $r, User $u): Response => $meshPages->show($r, $u),
        ));
        $this->router->post('/mesh', $this->admin($meshPages->save(...)));
        $this->router->post('/mesh/forget', $this->admin($meshPages->forget(...)));

        // Smartphones per QR-Code: Abruf durch die App, Verwaltung im Webclient, Sperren im Admin
        $mobile = new MobileController($pdo, new MobileDevices($pdo), $provisioning, $configurator, $audit, $modules);
        $this->router->prefix('/mobile/provision/', $mobile->provision(...));
        $this->router->get('/app/api/mobile', $this->webclient($mobile->list(...), true));
        $this->router->post('/app/api/mobile/create', $this->webclient($mobile->create(...), true));
        $this->router->post('/app/api/mobile/delete', $this->webclient($mobile->delete(...), true));
        $this->router->post('/extensions/mobile-qr', $this->admin($mobile->adminCreate(...)));
        $this->router->post('/phones/mobile/revoke', $this->admin($mobile->adminRevoke(...)));
        $this->router->post('/phones/mobile/delete', $this->admin($mobile->adminDelete(...)));
        $this->router->post('/phones/mobile/bulk', $this->admin($mobile->adminBulk(...)));
        // Telefonbuch für Smartphones per CardDAV (Anmeldung mit dem SIP-Zugang des Smartphones)
        $cardDav = new CardDavController(
            new MobileDevices($pdo),
            new AddressBook($pdo),
            $provisioning,
            (string) ($this->config['app_key'] ?? ''),
        );
        $this->router->tree(CardDavController::PATH, $cardDav->handle(...));
        $this->router->tree(
            '/.well-known/carddav',
            static fn (Request $r): Response => new Response('', 301, ['Location' => CardDavController::PATH . '/']),
        );

        // Warteschlangen: Live-Ansicht mit Wartenden, Agenten und Rückrufen
        $queuesModule = new QueuesModule($pdo);
        $queueLive = new QueueLiveController(
            $pdo,
            $engine,
            new QueueCallbacks($pdo, $engine, $configurator->callbackSpoolDirectory()),
            $queuesModule,
            $modules,
            $audit,
            $this->view,
        );
        $this->router->get('/queues/live', $this->admin($queueLive->show(...)));
        $this->router->post('/queues/live/action', $this->admin($queueLive->action(...)));

        $faxBoxes = new FaxBoxesModule($pdo);
        $faxPages = new FaxController(
            $pdo,
            $faxBoxes,
            $this->faxService($pdo, $engine, $configurator),
            $settings,
            $configurator,
            $modules,
            $audit,
            $this->view,
        );
        $this->router->get('/fax/journal', $this->admin($faxPages->journal(...)));
        $this->router->get('/fax/file', $this->admin($faxPages->file(...)));
        $this->router->post('/fax/action', $this->admin($faxPages->action(...)));
        $this->router->get('/fax/settings', $this->admin(
            static fn (Request $r, User $u): Response => $faxPages->showSettings($r, $u),
        ));
        $this->router->post('/fax/settings', $this->admin($faxPages->saveSettings(...)));

        $registered = [
            $phones,
            $extensions,
            new UsersModule($pdo),
            new GroupsModule($pdo),
            new ChatGroupsModule($pdo),
            $contacts,
            new TrunksModule($pdo, $engine),
            new InboundRulesModule($pdo),
            $schedules,
            $blocked,
            new OutboundRulesModule($pdo),
            $restrictions,
            $emergency,
            new IvrModule($pdo),
            $prompts,
            new RingGroupsModule($pdo),
            $queuesModule,
            new ParkingLotsModule($pdo),
            new ConferenceRoomsModule($pdo),
            new PagingModule($pdo),
            $faxBoxes,
            new SiteLinksModule($pdo),
        ];
        foreach ($registered as $module) {
            $modules->register($this->router, $module, $guard);
        }

        // Schnellsuche oben im Menü: Seiten und Einträge aller Bereiche
        $quickSearch = new QuickSearch($registered);
        $this->router->get('/api/search', $this->admin(
            static fn (Request $r, User $u): Response => Response::json([
                'results' => $quickSearch->search(mb_substr($r->query('q'), 0, 100)),
            ]),
        ));

        $reports = new ReportsController(
            $pdo,
            $settings,
            $engine,
            $audit,
            $modules,
            $this->view,
            $configurator->recordingsDirectory(),
        );
        $this->router->get('/call-log', $this->admin($reports->callLog(...)));
        $this->router->get('/call-log/export', $this->admin($reports->exportCallLog(...)));
        $this->router->post('/call-log/settings', $this->admin($reports->saveMasking(...)));
        $this->router->get('/reports', $this->admin($reports->reports(...)));
        $this->router->get('/recordings', $this->admin($reports->recordings(...)));
        $this->router->get('/recordings/file', $this->admin($reports->recordingFile(...)));
        $this->router->post('/recordings/delete', $this->admin($reports->deleteRecording(...)));
        $this->router->post('/recordings/settings', $this->admin($reports->saveRecordingSettings(...)));
    }

    private ?FaxService $fax = null;

    /**
     * Faxdienst für Admin und Webclient (Versand anlegen, Journal); Empfang und
     * Wählen übernimmt „bin/tx9 fax:run“.
     */
    private function faxService(PDO $pdo, PbxEngine $engine, AsteriskConfigurator $configurator): FaxService
    {
        return $this->fax ??= new FaxService(
            $pdo,
            new SettingsRepository($pdo),
            ($this->config['fax_converter'] ?? null) instanceof FaxConverter
                ? $this->config['fax_converter']
                : new GhostscriptConverter(),
            $engine,
            $configurator->faxSpoolDirectory(),
            AsteriskFactory::faxArchive($this->config),
            new EventLog($pdo),
            null,
            (string) ($this->config['app_name'] ?? 'TX9'),
        );
    }

    /**
     * Der Webclient bettet Meetings ein: Skript und Frame vom Jitsi-Server zulassen.
     */
    private function allowJitsi(Response $response): Response
    {
        $csp = $response->header('Content-Security-Policy');
        if ($csp === null || !$this->jitsi->isUsable()) {
            return $response;
        }
        $origin = $this->jitsi->baseUrl();

        return $response->withHeader('Content-Security-Policy', str_replace(
            "script-src 'self';",
            "script-src 'self' {$origin}; frame-src 'self' {$origin};",
            $csp,
        ));
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function secretBox(array $config): ?SecretBox
    {
        try {
            return new SecretBox((string) ($config['app_key'] ?? ''));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Profilbild eines Kontos für das Admin-Webinterface.
     */
    private static function avatar(PDO $pdo, int $id): Response
    {
        $avatar = UserProfile::avatar($pdo, $id);
        if ($avatar === null) {
            return new Response(t('Nicht gefunden'), 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return new Response($avatar['data'], 200, [
            'Content-Type' => $avatar['mime'],
            'Content-Length' => (string) strlen($avatar['data']),
            'Cache-Control' => 'private, max-age=86400',
        ]);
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
        $this->router->post('/backup/verify', $this->admin($backup->verify(...)));
        $this->router->get('/backup/report', $this->admin($backup->report(...)));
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
            $this->translator,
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
        Translator::setCurrent($this->translator);
        $chosen = $this->resolveLocale($request);
        // Vor der Anmeldung gilt das im Browser gemerkte Design, danach das des Kontos
        $this->view->share('uiDesign', UiDesign::fromCookie($request));
        // Nachtmodus gilt je Browser, das Farbschema für die ganze Anlage
        $this->view->share('uiTheme', UiTheme::fromCookie($request));
        if (!$this->installerActive) {
            try {
                $this->view->share('themeVersion', $this->colorScheme->version());
            } catch (Throwable $e) {
                error_log('[TX9] Farbschema: ' . $e->getMessage());
            }
        }

        if ($this->installerActive && !str_starts_with($request->path, '/install')) {
            return SecurityHeaders::apply(Response::redirect('/install'), $request->isHttps());
        }

        try {
            $response = $this->router->dispatch($request);
        } catch (Throwable $e) {
            error_log('[TX9] ' . $e);
            $message = !empty($this->config['debug'])
                ? (string) $e
                : t('Interner Fehler. Details stehen im Server-Log.');
            $response = new Response($message, 500, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        if ($chosen !== null) {
            // Gewählte Sprache ein Jahr in diesem Browser merken
            $response = $response->withHeader('Set-Cookie', sprintf(
                '%s=%s; Path=/; Max-Age=31536000; SameSite=Lax; HttpOnly%s',
                Translator::COOKIE,
                $chosen,
                $request->isHttps() ? '; Secure' : '',
            ));
        }

        return SecurityHeaders::apply($response, $request->isHttps());
    }

    /**
     * Sprache der Anfrage (F-ADM-08): ausdrücklich gewählt (?lang=), in der
     * Sitzung oder im Cookie gemerkt, Standard der Anlage, Browsersprache,
     * sonst Deutsch. Gibt die Sprache zurück, wenn sie gerade gewählt wurde.
     */
    private function resolveLocale(Request $request): ?string
    {
        $chosen = $request->query('lang');
        if ($chosen !== '' && $this->translator->isAvailable($chosen)) {
            $this->session->set('locale', $chosen);
            $this->translator->setLocale($chosen);

            return $chosen;
        }

        $remembered = $this->session->get('locale');
        $candidates = [
            is_string($remembered) ? $remembered : '',
            $request->cookie(Translator::COOKIE) ?? $request->cookie(Translator::LEGACY_COOKIE) ?? '',
            $this->defaultLocale(),
            $this->translator->negotiate($request->header('Accept-Language')) ?? '',
        ];
        foreach ($candidates as $locale) {
            if ($locale !== '' && $this->translator->isAvailable($locale)) {
                $this->translator->setLocale($locale);

                return null;
            }
        }
        $this->translator->setLocale(Translator::SOURCE);

        return null;
    }

    private function defaultLocale(): string
    {
        try {
            return $this->settings->get('default_language');
        } catch (Throwable) {
            return ''; // Vor der Einrichtung gibt es die Tabelle noch nicht
        }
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
            $this->view->share('uiDesign', $this->designs->forUser($user->id));

            return $handler($request, $user);
        };
    }
}
