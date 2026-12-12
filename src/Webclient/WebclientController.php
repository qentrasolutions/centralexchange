<?php

declare(strict_types=1);

namespace Tx9\Webclient;

use Tx9\Fax\FaxJobs;
use Tx9\Asterisk\AsteriskConfigurator;
use Tx9\Asterisk\ConfigGenerator;
use Tx9\Audit\AuditLogger;
use Tx9\Auth\AuthService;
use Tx9\Branding\Branding;
use Tx9\Auth\LoginResult;
use Tx9\Auth\User;
use Tx9\Auth\UserProfile;
use Tx9\Http\Csrf;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Mail\MailSettings;
use Tx9\Network\NetworkSettings;
use Tx9\Pbx\PbxEngine;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\FeatureCodes;
use Tx9\Telephony\FollowMe;
use Tx9\Telephony\SpyMode;
use Tx9\Telephony\Supervision;
use Tx9\View\View;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Benutzer-Webclient (Lastenheft Abschnitt 5.12) unter /app: Anmeldung,
 * Oberfläche und die JSON-Schnittstelle, die das Skript im Browser nutzt.
 *
 * Jede Person sieht und ändert nur ihre eigene Nebenstelle, ihre eigenen
 * Kontakte und ihre eigene Mailbox. Die Rolle spielt hier keine Rolle; ins
 * Admin-Webinterface kommen weiterhin nur Admin-Rollen.
 */
final class WebclientController
{
    private const FORWARD_FIELDS = ['forward_always', 'forward_busy', 'forward_no_answer', 'forward_unavailable'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly AuthService $auth,
        private readonly Csrf $csrf,
        private readonly View $view,
        private readonly PbxEngine $engine,
        private readonly AsteriskConfigurator $configurator,
        private readonly AuditLogger $audit,
        private readonly SettingsRepository $settings,
        private readonly Presence $presence,
        private readonly Team $team,
        private readonly CallHistory $calls,
        private readonly ContactBook $contacts,
        private readonly Voicemail $voicemail,
        private readonly Chat $chat,
        /** @var array<string, mixed> */
        private readonly array $config = [],
        private readonly ?Branding $branding = null,
    ) {
    }

    // ------------------------------------------------------------- Anmeldung

    public function showLogin(Request $request): Response
    {
        if ($this->auth->user() !== null) {
            return Response::redirect('/app');
        }

        return $this->loginPage(null, '');
    }

    public function login(Request $request): Response
    {
        if (!$this->csrf->isValid($request->input('_csrf'))) {
            return $this->loginPage(
                t('Die Sitzung ist abgelaufen. Bitte erneut anmelden.'),
                $request->input('login'),
                400,
            );
        }
        $result = $this->auth->attempt(
            $request->input('login'),
            $request->input('password'),
            $request->clientIp(),
            webclient: true,
        );
        if ($result === LoginResult::Success) {
            $this->csrf->rotate();

            return Response::redirect('/app');
        }
        if ($result === LoginResult::TwoFactorRequired) {
            return Response::redirect('/app/login/two-factor');
        }

        $status = $result === LoginResult::Locked ? 429 : 401;

        return $this->loginPage($result->message(), $request->input('login'), $status);
    }

    public function showSecondFactor(Request $request): Response
    {
        if (!$this->auth->hasPendingSecondFactor()) {
            return Response::redirect('/app/login');
        }

        return new Response($this->view->render('login-two-factor', [
            'error' => null,
            'action' => '/app/login/two-factor',
            'subtitle' => t('Webclient'),
        ]));
    }

    public function secondFactor(Request $request): Response
    {
        if (!$this->csrf->isValid($request->input('_csrf'))) {
            return Response::redirect('/app/login');
        }
        $result = $this->auth->attemptSecondFactor($request->input('code'), $request->clientIp());
        if ($result === LoginResult::Success) {
            $this->csrf->rotate();

            return Response::redirect('/app');
        }
        if ($result === LoginResult::Expired || $result === LoginResult::Locked) {
            return $this->loginPage($result->message(), '', $result === LoginResult::Locked ? 429 : 401);
        }

        return new Response($this->view->render('login-two-factor', [
            'error' => $result->message(),
            'action' => '/app/login/two-factor',
            'subtitle' => t('Webclient'),
        ]), 401);
    }

    public function logout(Request $request): Response
    {
        if ($this->csrf->isValid($request->input('_csrf'))) {
            $this->auth->logout($request->clientIp());
        }

        return Response::redirect('/app/login');
    }

    private function loginPage(?string $error, string $login, int $status = 200): Response
    {
        return new Response($this->view->render('login', [
            'error' => $error,
            'login' => $login,
            'action' => '/app/login',
            'subtitle' => t('Webclient'),
            'loginLabel' => t('E-Mail, Benutzername oder Nebenstelle'),
            'switchLink' => ['href' => '/login', 'label' => t('Zum Admin-Webinterface')],
        ]), $status);
    }

    // ------------------------------------------------------------ Oberfläche

    public function app(Request $request, User $user): Response
    {
        $wsUrl = $this->wsUrl($request);
        $html = $this->view->render('webclient/app', [
            'user' => $user,
            'profile' => UserProfile::find($this->pdo, $user->id),
            'extension' => $this->extension($user),
            'statuses' => PresenceStatus::options(),
            'voicemailCode' => FeatureCodes::fromSettings((new SettingsRepository($this->pdo))->all())
                ->get(FeatureCodes::VOICEMAIL),
        ]);

        // Eigene CSP: der Webclient verbindet sich per WebSocket mit Asterisk (SIP über WSS).
        $origin = preg_replace('#^(wss?://[^/]+).*$#', '$1', $wsUrl);

        return (new Response($html))->withHeader(
            'Content-Security-Policy',
            "default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; style-src 'self'; "
            . "script-src 'self'; connect-src 'self' {$origin}; worker-src 'self'; manifest-src 'self'; "
            . "frame-ancestors 'none'; form-action 'self'; base-uri 'none'",
        )->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Web-App-Manifest: der Webclient lässt sich als eigenes Fenster
     * installieren (F-WC-10).
     */
    public function manifest(Request $request): Response
    {
        $brand = $this->branding?->view();
        $name = $brand['title'] ?? (string) ($this->config['app_name'] ?? 'TX9');
        // Eigenes Symbol (oder eigenes Logo) ersetzt die mitgelieferten App-Icons
        $icons = $brand !== null && $brand['iconCustom']
            ? [['src' => $brand['iconUrl'], 'sizes' => 'any', 'purpose' => 'any']]
            : [
                ['src' => '/assets/img/app-icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/assets/img/app-icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
                [
                    'src' => '/assets/img/app-icon-512.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'maskable',
                ],
            ];

        return new Response((string) json_encode([
            'name' => $name . ' ' . t('Webclient'),
            'short_name' => $name,
            'id' => '/app',
            'start_url' => '/app',
            'scope' => '/app',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#1d2733',
            'theme_color' => '#1d2733',
            // Smartphones verlangen PNG-Icons (192 und 512 px)
            'icons' => $icons,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 200, [
            'Content-Type' => 'application/manifest+json; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function avatar(Request $request, User $user): Response
    {
        $avatar = UserProfile::avatar($this->pdo, (int) $request->query('id'));
        if ($avatar === null) {
            return new Response(t('Nicht gefunden'), 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return new Response($avatar['data'], 200, [
            'Content-Type' => $avatar['mime'],
            'Content-Length' => (string) strlen($avatar['data']),
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    // ------------------------------------------------------- JSON: Grunddaten

    /**
     * Alles, was der Client beim Start braucht: Konto, Nebenstelle, SIP-Zugang
     * für den Browser-Endpunkt, Status und Umleitungen.
     */
    public function bootstrap(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        $profile = UserProfile::find($this->pdo, $user->id);
        $presence = $this->presence->get($user->id);
        $stun = NetworkSettings::stunServer($this->settings->all());

        $data = [
            'user' => [
                'id' => $user->id,
                'name' => $profile?->name() ?? $user->name(),
                'email' => $user->email,
                'avatar_url' => $profile?->avatarUrl('/app/avatar'),
                'department' => $profile?->fields['department'] ?? '',
                'can_admin' => $user->role->canAccessAdmin(),
                'can_edit_phonebook' => $this->contacts->canEditCompany($user),
                'reception' => $user->role->canUseReception(),
            ],
            'presence' => [
                'status' => $presence['status']->value,
                'message' => $presence['message'],
                'until' => $presence['until'],
            ],
            'statuses' => PresenceStatus::options(),
            'extension' => null,
            'sip' => null,
        ];
        if ($ext !== null) {
            $host = $this->sipDomain($request);
            $data['extension'] = [
                'id' => (int) $ext['id'],
                'number' => (string) $ext['number'],
                'name' => (string) $ext['display_name'],
                'voicemail' => (int) $ext['voicemail_enabled'] === 1,
                'forwarding' => $this->forwarding($ext, $presence['away_target']),
                'followme' => $this->followMe($ext),
                'notifications' => $this->notifications($ext),
                'supervision' => $this->supervision($ext),
                'park_code' => FeatureCodes::fromSettings($this->settings->all())->get(FeatureCodes::PARK),
                'can_park' => (int) $this->pdo->query('SELECT COUNT(*) FROM parking_lots')->fetchColumn() > 0,
                'pickup_code' => FeatureCodes::fromSettings($this->settings->all())->get(FeatureCodes::DIRECTED_PICKUP),
            ];
            $data['sip'] = [
                'ws_url' => $this->wsUrl($request),
                'uri' => 'sip:' . ConfigGenerator::webEndpointName($ext) . '@' . $host,
                'username' => ConfigGenerator::webEndpointName($ext),
                'password' => (string) $ext['sip_secret'],
                'display_name' => (string) $ext['display_name'],
                'ice_servers' => $stun === null ? [] : [['urls' => 'stun:' . $stun]],
            ];
        }

        return self::json($data);
    }

    // ------------------------------------------------- JSON: Team und Präsenz

    public function team(Request $request, User $user): Response
    {
        $this->presence->expire();
        $ext = $this->extension($user);
        $missed = 0;
        $voicemail = 0;
        if ($ext !== null) {
            $missed = $this->calls->missedSince(
                (string) $ext['number'],
                ConfigGenerator::endpointName($ext),
                $this->presence->callsSeenAt($user->id),
            );
            try {
                $voicemail = $this->voicemail->unheardCount((string) $ext['number']);
            } catch (Throwable) {
                $voicemail = 0;
            }
        }

        $members = $this->team->members($user->id);
        $spyTargets = $ext === null ? [] : Supervision::targetsOf($this->pdo, $ext);
        foreach ($members as &$member) {
            $member['can_spy'] = isset($spyTargets[(int) $member['id']]);
        }
        unset($member);

        return self::json([
            'members' => $members,
            'presence' => $this->presenceOf($user),
            'parked' => $ext === null ? [] : $this->team->parked(),
            'emergency' => $ext === null ? [] : $this->team->emergencyCalls((int) $ext['id']),
            'counters' => [
                'missed' => $missed,
                'voicemail' => $voicemail,
                'chat' => $this->chat->unreadTotal($user->id),
                'fax' => (new FaxJobs($this->pdo))->unseenCount($user->id),
            ],
        ]);
    }

    public function setPresence(Request $request, User $user): Response
    {
        $status = PresenceStatus::tryFrom($request->input('status'));
        if ($status === null) {
            return self::error(t('Unbekannter Status.'));
        }
        $minutes = (int) $request->input('minutes', '0');
        $until = $minutes > 0 && $minutes <= 24 * 60 * 7
            ? gmdate('Y-m-d H:i:s', time() + $minutes * 60)
            : null;
        $ext = $this->extension($user);
        $this->presence->set(
            $user->id,
            $ext === null ? null : (string) $ext['number'],
            $status,
            $request->input('message'),
            $until,
        );

        return self::json(['presence' => $this->presenceOf($user)]);
    }

    public function favorite(Request $request, User $user): Response
    {
        $this->team->setFavorite($user->id, (int) $request->input('extension_id'), $request->input('favorite') === '1');

        return self::json(['ok' => true]);
    }

    // ------------------------------------------------------- JSON: Anrufliste

    public function callLog(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        if ($ext === null) {
            return self::json(['calls' => []]);
        }
        $filter = in_array($request->query('filter'), CallHistory::FILTERS, true) ? $request->query('filter') : 'all';

        return self::json([
            'calls' => $this->calls->forExtension(
                (string) $ext['number'],
                ConfigGenerator::endpointName($ext),
                $filter,
            ),
        ]);
    }

    public function callsSeen(Request $request, User $user): Response
    {
        $this->presence->markCallsSeen($user->id);

        return self::json(['ok' => true]);
    }

    /**
     * Klick-zum-Wählen über das Tischtelefon (F-WC-04): Asterisk ruft zuerst
     * das eigene Telefon an und wählt nach dem Abheben die Nummer.
     */
    public function dialViaPhone(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        $number = (string) preg_replace('/[\s\/()-]/', '', $request->input('number'));
        if ($ext === null) {
            return self::error(t('Diesem Konto ist keine Nebenstelle zugeordnet.'));
        }
        if (preg_match('/^\+?[0-9*#]{1,32}$/', $number) !== 1) {
            return self::error(t('Ungültige Rufnummer: {number}', ['number' => $number]));
        }
        if (str_starts_with($number, '+')) {
            // Internationale Schreibweise: mit Amtsholung und 00 wählen
            $number = $this->settings->get('outbound_prefix', '0') . '00' . substr($number, 1);
        }
        try {
            $this->engine->originate(
                'PJSIP/' . ConfigGenerator::endpointName($ext),
                'tx9-internal',
                $number,
                sprintf('"%s" <%s>', str_replace('"', '', $number), $number),
            );
        } catch (RuntimeException $e) {
            return self::error(
                t('Anruf über das Telefon nicht möglich: {reason}', ['reason' => $e->getMessage()]),
                502,
            );
        }

        return self::json(['ok' => true]);
    }

    // --------------------------------------------------------- JSON: Kontakte

    public function contactList(Request $request, User $user): Response
    {
        $book = $request->query('book');
        $book = in_array($book, ['all', 'company', 'personal'], true) ? $book : 'all';

        return self::json([
            'contacts' => $this->contacts->search(
                $user->id,
                $request->query('q'),
                $book,
                companyEditable: $this->contacts->canEditCompany($user),
            ),
        ]);
    }

    /**
     * Speichert einen persönlichen Kontakt oder, mit book=company bzw. beim
     * Ändern eines Firmeneintrags, einen Eintrag im Firmentelefonbuch.
     */
    public function contactSave(Request $request, User $user): Response
    {
        $input = [];
        foreach (array_keys(ContactBook::FIELDS) as $field) {
            $input[$field] = $request->input($field);
        }
        $id = $request->input('id') === '' ? null : (int) $request->input('id');
        $company = $id === null ? $request->input('book') === 'company' : $this->contacts->isCompany($id);
        if ($company && !$this->contacts->canEditCompany($user)) {
            return self::error(t('Keine Berechtigung, das Firmentelefonbuch zu ändern.'), 403);
        }
        try {
            $id = $this->contacts->save($user->id, $id, $input, $company);
        } catch (InvalidArgumentException $e) {
            return self::error($e->getMessage());
        }
        if (!$company) {
            return self::json(['id' => $id]);
        }

        return self::json(['id' => $id, 'warning' => $this->companyChanged($user, 'save', $id, $input, $request)]);
    }

    public function contactDelete(Request $request, User $user): Response
    {
        $id = (int) $request->input('id');
        try {
            $company = $this->contacts->delete($user->id, $id, $this->contacts->canEditCompany($user));
        } catch (InvalidArgumentException $e) {
            return self::error($e->getMessage(), 403);
        }
        if (!$company) {
            return self::json(['ok' => true]);
        }

        return self::json(['ok' => true, 'warning' => $this->companyChanged($user, 'delete', $id, [], $request)]);
    }

    /**
     * Änderung am Firmentelefonbuch protokollieren und die Namensanzeige in
     * Asterisk neu erzeugen. Gibt eine Warnung zurück, falls das nicht ging.
     *
     * @param array<string, string> $values
     */
    private function companyChanged(User $user, string $action, int $id, array $values, Request $request): ?string
    {
        $this->audit->log(
            $user->id,
            $user->username,
            'webclient.phonebook.' . $action,
            'contact',
            (string) $id,
            $values,
            $request->clientIp(),
        );
        try {
            $this->configurator->apply();
        } catch (Throwable $e) {
            error_log('[TX9] Firmentelefonbuch übernehmen: ' . $e->getMessage());

            return t('Gespeichert, aber Asterisk konnte nicht neu geladen werden.');
        }

        return null;
    }

    // -------------------------------------------------------- JSON: Voicemail

    public function voicemailList(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        if ($ext === null) {
            return self::json(['messages' => [], 'available' => false]);
        }
        try {
            $messages = $this->voicemail->messages((string) $ext['number']);
        } catch (Throwable) {
            $messages = [];
        }

        return self::json(['messages' => $messages, 'available' => (int) $ext['voicemail_enabled'] === 1]);
    }

    public function voicemailAudio(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        $path = $ext === null ? null : $this->voicemail->audioPath(
            (string) $ext['number'],
            $request->query('folder'),
            $request->query('file'),
        );
        if ($path === null) {
            return new Response(t('Nicht gefunden'), 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $response = Response::download($path, 'voicemail-' . $ext['number'] . '-' . $request->query('file') . '.wav')
            ->withHeader('Content-Type', 'audio/wav')
            ->withHeader('Cache-Control', 'private, no-store');
        if ($request->query('download') !== '1') {
            $response = $response->withHeader('Content-Disposition', 'inline');
        }

        return $response;
    }

    public function voicemailDelete(Request $request, User $user): Response
    {
        return $this->voicemailAction($user, fn (string $mailbox): bool => $this->voicemail->delete(
            $mailbox,
            $request->input('id'),
        ), 'webclient.voicemail_delete', $request);
    }

    public function voicemailHeard(Request $request, User $user): Response
    {
        return $this->voicemailAction($user, fn (string $mailbox): bool => $this->voicemail->markHeard(
            $mailbox,
            $request->input('id'),
        ), null, $request);
    }

    /**
     * @param callable(string): bool $action
     */
    private function voicemailAction(User $user, callable $action, ?string $audit, Request $request): Response
    {
        $ext = $this->extension($user);
        if ($ext === null) {
            return self::error(t('Diesem Konto ist keine Nebenstelle zugeordnet.'));
        }
        try {
            $done = $action((string) $ext['number']);
        } catch (RuntimeException $e) {
            return self::error($e->getMessage(), 502);
        }
        if ($audit !== null && $done) {
            $this->audit->log(
                $user->id,
                $user->username,
                $audit,
                'voicemail',
                (string) $ext['number'],
                ['id' => $request->input('id')],
                $request->clientIp(),
            );
        }

        return self::json(['ok' => $done]);
    }

    // ---------------------------------------------------- JSON: Warteschlangen

    public function queues(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        if ($ext === null) {
            return self::json(['queues' => []]);
        }
        $number = (string) $ext['number'];
        $stmt = $this->pdo->prepare(
            'SELECT q.id, q.name, q.number, (m.extension_id IS NOT NULL) AS static_member'
            . ' FROM queues q LEFT JOIN queue_members m ON m.queue_id = q.id AND m.extension_id = ?'
            . ' ORDER BY q.name',
        );
        $stmt->execute([(int) $ext['id']]);
        $live = $this->engine->queues();
        $open = $this->pdo->query(
            "SELECT queue_id, COUNT(*) FROM queue_callbacks WHERE status IN ('waiting', 'queued', 'calling', 'retry')"
            . ' GROUP BY queue_id',
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        $queues = [];
        foreach ($stmt->fetchAll() as $row) {
            $state = $live['tx9-queue-' . (int) $row['id']] ?? null;
            $agent = null;
            foreach ($state['agents'] ?? [] as $candidate) {
                if ($candidate['name'] === $number) {
                    $agent = $candidate;
                }
            }
            $queues[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'number' => (string) $row['number'],
                'static' => (int) $row['static_member'] === 1,
                'logged_in' => (int) $row['static_member'] === 1 || $agent !== null,
                'paused' => (bool) ($agent['paused'] ?? false),
                'waiting' => (int) ($state['waiting'] ?? 0),
                'longest_wait' => (int) ($state['longest_wait'] ?? 0),
                'agents' => count($state['agents'] ?? []),
                'free' => count(array_filter(
                    $state['agents'] ?? [],
                    static fn (array $a): bool => $a['status'] === '1' && !$a['paused'],
                )),
                'callbacks' => (int) ($open[(int) $row['id']] ?? 0),
                'callers' => array_map(static fn (array $c): array => [
                    'position' => $c['position'],
                    'number' => preg_match('#^Local/\d+-\d+-(\d+)@tx9-qcb-wait-#', $c['channel'], $m) === 1
                        ? $m[1] : $c['number'],
                    'callback' => str_contains($c['channel'], '@tx9-qcb-wait-'),
                    'wait' => $c['wait'],
                ], $state['callers'] ?? []),
            ];
        }

        return self::json(['queues' => $queues]);
    }

    public function queueLogin(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        $stmt = $this->pdo->prepare('SELECT id, name FROM queues WHERE id = ?');
        $stmt->execute([(int) $request->input('queue_id')]);
        $queue = $stmt->fetch();
        if ($ext === null || $queue === false) {
            return self::error(t('Warteschlange nicht gefunden.'), 404);
        }
        $number = (string) $ext['number'];
        $name = 'tx9-queue-' . (int) $queue['id'];
        $interface = "Local/{$number}@tx9-agent/n";
        $login = $request->input('login') === '1';
        try {
            if ($login) {
                $this->engine->queueLogin($name, $interface, $number, "hint:{$number}@tx9-local");
            } else {
                $this->engine->queueLogout($name, $interface);
            }
        } catch (RuntimeException $e) {
            return self::error($e->getMessage(), 502);
        }
        $this->audit->log(
            $user->id,
            $user->username,
            $login ? 'webclient.queue_login' : 'webclient.queue_logout',
            'queue',
            (string) $queue['id'],
            ['extension' => $number],
            $request->clientIp(),
        );

        return self::json(['ok' => true]);
    }

    /** Eigene Pause in einer Warteschlange (keine Anrufe, bleibt angemeldet). */
    public function queuePause(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        $stmt = $this->pdo->prepare('SELECT id FROM queues WHERE id = ?');
        $stmt->execute([(int) $request->input('queue_id')]);
        $queueId = $stmt->fetchColumn();
        if ($ext === null || $queueId === false) {
            return self::error(t('Warteschlange nicht gefunden.'), 404);
        }
        $number = (string) $ext['number'];
        $paused = $request->input('paused') === '1';
        try {
            $this->engine->queuePause(
                'tx9-queue-' . (int) $queueId,
                "Local/{$number}@tx9-agent/n",
                $paused,
                $paused ? t('Pause') : '',
            );
        } catch (RuntimeException $e) {
            return self::error($e->getMessage(), 502);
        }
        $this->audit->log(
            $user->id,
            $user->username,
            $paused ? 'webclient.queue_pause' : 'webclient.queue_unpause',
            'queue',
            (string) $queueId,
            ['extension' => $number],
            $request->clientIp(),
        );

        return self::json(['ok' => true]);
    }

    // ------------------------------------------------- JSON: Umleitungen

    /**
     * Rufumleitung selbst einstellen (F-WC-13). Die festen Umleitungen gehen
     * in die Asterisk-Konfiguration, das Ziel bei Abwesenheit gilt sofort.
     */
    public function saveForwarding(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        if ($ext === null) {
            return self::error(t('Diesem Konto ist keine Nebenstelle zugeordnet.'));
        }
        $number = (string) $ext['number'];
        $values = [];
        try {
            foreach ([...self::FORWARD_FIELDS, 'away_target'] as $field) {
                $values[$field] = self::forwardTarget($request->input($field), $number);
            }
        } catch (InvalidArgumentException $e) {
            return self::error($e->getMessage());
        }
        $timeout = (int) $request->input('ring_timeout_seconds', (string) $ext['ring_timeout_seconds']);
        $timeout = max(5, min(120, $timeout));

        $this->pdo->prepare(
            'UPDATE extensions SET forward_always = ?, forward_busy = ?, forward_no_answer = ?,'
            . ' forward_unavailable = ?, ring_timeout_seconds = ? WHERE id = ?',
        )->execute([
            $values['forward_always'] ?: null,
            $values['forward_busy'] ?: null,
            $values['forward_no_answer'] ?: null,
            $values['forward_unavailable'] ?: null,
            $timeout,
            (int) $ext['id'],
        ]);
        $this->presence->setAwayTarget($user->id, $number, $values['away_target']);
        $this->audit->log(
            $user->id,
            $user->username,
            'webclient.forwarding',
            'extension',
            (string) $ext['id'],
            $values + ['ring_timeout_seconds' => $timeout],
            $request->clientIp(),
        );

        $warning = null;
        try {
            $this->configurator->apply();
        } catch (Throwable $e) {
            error_log('[TX9] Umleitung übernehmen: ' . $e->getMessage());
            $warning = t('Gespeichert, aber Asterisk konnte nicht neu geladen werden.');
        }
        $ext = $this->extension($user) ?? $ext;

        return self::json([
            'forwarding' => $this->forwarding($ext, $values['away_target']),
            'warning' => $warning,
        ]);
    }

    /**
     * Follow Me selbst einstellen. Speichern schaltet es auch wieder ein,
     * falls es am Telefon per Funktionscode ausgeschaltet war.
     */
    public function saveFollowMe(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        if ($ext === null) {
            return self::error(t('Diesem Konto ist keine Nebenstelle zugeordnet.'));
        }
        $number = (string) $ext['number'];
        try {
            $strategy = FollowMe::strategy($request->input('strategy', FollowMe::SEQUENTIAL));
            $entries = FollowMe::parse(
                $request->inputArray('numbers'),
                $request->inputArray('seconds'),
                $number,
            );
        } catch (InvalidArgumentException $e) {
            return self::error($e->getMessage());
        }
        $enabled = $request->input('enabled') === '1';
        if ($enabled && $entries === []) {
            return self::error(t('Für Follow Me bitte mindestens ein Ziel eintragen.'));
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'UPDATE extensions SET followme_enabled = ?, followme_strategy = ?, followme_confirm = ? WHERE id = ?',
            )->execute([$enabled ? 1 : 0, $strategy, $request->input('confirm') === '1' ? 1 : 0, (int) $ext['id']]);
            FollowMe::save($this->pdo, (int) $ext['id'], $entries);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'webclient.followme',
            'extension',
            (string) $ext['id'],
            ['enabled' => $enabled, 'strategy' => $strategy, 'targets' => array_column($entries, 'number')],
            $request->clientIp(),
        );

        $warning = null;
        try {
            $this->engine->databaseDelete('tx9/fmoff', $number);
        } catch (Throwable) {
            // nicht per Telefon ausgeschaltet oder Asterisk nicht erreichbar
        }
        try {
            $this->configurator->apply();
        } catch (Throwable $e) {
            error_log('[TX9] Follow Me übernehmen: ' . $e->getMessage());
            $warning = t('Gespeichert, aber Asterisk konnte nicht neu geladen werden.');
        }

        return self::json([
            'followme' => $this->followMe($this->extension($user) ?? $ext),
            'warning' => $warning,
        ]);
    }

    /**
     * E-Mail-Benachrichtigungen selbst einstellen: Sprachnachrichten als Anhang
     * (optional danach aus der Mailbox löschen) und verpasste Anrufe. Die
     * Adresse und den SMTP-Versand richtet der Administrator ein.
     */
    public function saveNotifications(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        if ($ext === null) {
            return self::error(t('Diesem Konto ist keine Nebenstelle zugeordnet.'));
        }
        $values = [
            'voicemail_email' => $request->input('voicemail_email') === '1' ? 1 : 0,
            'voicemail_email_delete' => $request->input('voicemail_email_delete') === '1' ? 1 : 0,
            'missed_call_email' => $request->input('missed_call_email') === '1' ? 1 : 0,
        ];
        if ($values['voicemail_email'] === 0) {
            $values['voicemail_email_delete'] = 0; // ohne Versand ginge die Nachricht verloren
        }
        $this->pdo->prepare(
            'UPDATE extensions SET voicemail_email = ?, voicemail_email_delete = ?, missed_call_email = ? WHERE id = ?',
        )->execute([...array_values($values), (int) $ext['id']]);
        $this->audit->log(
            $user->id,
            $user->username,
            'webclient.notifications',
            'extension',
            (string) $ext['id'],
            $values,
            $request->clientIp(),
        );

        $warning = null;
        try {
            $this->configurator->apply();
        } catch (Throwable $e) {
            error_log('[TX9] E-Mail-Benachrichtigungen übernehmen: ' . $e->getMessage());
            $warning = t('Gespeichert, aber Asterisk konnte nicht neu geladen werden.');
        }

        return self::json([
            'notifications' => $this->notifications($this->extension($user) ?? $ext),
            'warning' => $warning,
        ]);
    }

    /**
     * Was die Nebenstelle per E-Mail bekommt und ob der Versand überhaupt möglich ist.
     *
     * @param array<string, mixed> $ext
     * @return array<string, mixed>
     */
    private function notifications(array $ext): array
    {
        try {
            $mail = MailSettings::fromSettings($this->settings->all());
        } catch (Throwable) {
            $mail = new MailSettings();
        }
        $email = (string) ($ext['email'] ?? '');

        return [
            // Warum sich nichts einstellen lässt: smtp = Versand nicht eingerichtet,
            // disabled = beide Benachrichtigungen unter Einstellungen > E-Mail abgeschaltet
            'reason' => !$mail->isUsable() ? 'smtp' : (!$mail->voicemail && !$mail->missedCalls ? 'disabled' : ''),
            'mailbox' => (int) $ext['voicemail_enabled'] === 1,
            'email' => MailSettings::isAddress($email) ? $email : '',
            'voicemail_available' => $mail->sendsVoicemail() && (int) $ext['voicemail_enabled'] === 1,
            'missed_available' => $mail->sendsMissedCalls(),
            'voicemail_email' => (int) ($ext['voicemail_email'] ?? 1) === 1,
            'voicemail_email_delete' => (int) ($ext['voicemail_email_delete'] ?? 0) === 1,
            'missed_call_email' => (int) ($ext['missed_call_email'] ?? 0) === 1,
        ];
    }

    /**
     * @param array<string, mixed> $ext
     * @return array<string, mixed>
     */
    private function followMe(array $ext): array
    {
        $paused = false;
        if ((int) ($ext['followme_enabled'] ?? 0) === 1) {
            try {
                $paused = $this->engine->databaseGet('tx9/fmoff', (string) $ext['number']) !== null;
            } catch (Throwable) {
                $paused = false;
            }
        }

        return [
            'enabled' => (int) ($ext['followme_enabled'] ?? 0) === 1,
            'paused' => $paused,
            'strategy' => (string) ($ext['followme_strategy'] ?? FollowMe::SEQUENTIAL),
            'confirm' => (int) ($ext['followme_confirm'] ?? 1) === 1,
            'entries' => FollowMe::load($this->pdo, (int) $ext['id']),
            'max_entries' => FollowMe::MAX_ENTRIES,
            'toggle_code' => FeatureCodes::fromSettings($this->settings->all())->get(FeatureCodes::FOLLOWME_TOGGLE),
        ];
    }

    /**
     * Was die eigene Nebenstelle beim Mithören darf und mit welchen Codes.
     *
     * @param array<string, mixed> $ext
     * @return array{level: int, codes: array<string, string>}
     */
    private function supervision(array $ext): array
    {
        $mode = SpyMode::fromRow($ext);
        $codes = [];
        $all = FeatureCodes::fromSettings($this->settings->all());
        foreach ([SpyMode::Listen, SpyMode::Whisper, SpyMode::Barge] as $wanted) {
            if ($mode->allows($wanted)) {
                $codes[$wanted->value] = $all->get((string) $wanted->featureCode());
            }
        }

        return ['level' => $mode->level(), 'codes' => $codes];
    }

    private static function forwardTarget(string $value, string $own): string
    {
        $value = (string) preg_replace('/[\s\/()-]/', '', $value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/^\+?[0-9]{2,32}$/', $value) !== 1) {
            throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $value]));
        }
        if ($value === $own) {
            throw new InvalidArgumentException(t('Eine Nebenstelle kann nicht auf sich selbst umleiten.'));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $ext
     * @return array<string, string|int>
     */
    private function forwarding(array $ext, string $awayTarget): array
    {
        $data = ['ring_timeout_seconds' => (int) $ext['ring_timeout_seconds'], 'away_target' => $awayTarget];
        foreach (self::FORWARD_FIELDS as $field) {
            $data[$field] = (string) ($ext[$field] ?? '');
        }

        return $data;
    }

    // ---------------------------------------------------------------- Hilfen

    /**
     * Die Nebenstelle des Kontos (extensions.user_id), bei mehreren die kleinste Nummer.
     *
     * @return array<string, mixed>|null
     */
    public function extension(User $user): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM extensions WHERE user_id = ? AND enabled = 1 ORDER BY number LIMIT 1',
        );
        $stmt->execute([$user->id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return array{status: string, label: string, message: string, until: ?string}
     */
    private function presenceOf(User $user): array
    {
        $presence = $this->presence->get($user->id);
        $until = null;
        if ($presence['until'] !== null) {
            $until = (new DateTimeImmutable($presence['until'] . ' UTC'))->format(DATE_ATOM);
        }

        return [
            'status' => $presence['status']->value,
            'label' => $presence['status']->label(),
            'message' => $presence['message'],
            'until' => $until,
        ];
    }

    private function wsUrl(Request $request): string
    {
        $configured = (string) ($this->config['webclient']['ws_url'] ?? '');
        if ($configured !== '' && preg_match('#^wss?://[A-Za-z0-9.:\[\]-]+(/[A-Za-z0-9/_-]*)?$#', $configured) === 1) {
            return $configured;
        }

        return 'wss://' . $this->sipDomain($request, withPort: true) . '/ws';
    }

    private function sipDomain(Request $request, bool $withPort = false): string
    {
        $host = strtolower((string) $request->header('Host'));
        if (preg_match('/^[a-z0-9.-]+(:[0-9]{1,5})?$|^\[[0-9a-f:]+\](:[0-9]{1,5})?$/', $host) !== 1) {
            $host = 'localhost';
        }

        return $withPort ? $host : (string) preg_replace('/:[0-9]+$/', '', $host);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status)->withHeader('Cache-Control', 'no-store');
    }

    private static function error(string $message, int $status = 422): Response
    {
        return self::json(['error' => $message], $status);
    }
}
