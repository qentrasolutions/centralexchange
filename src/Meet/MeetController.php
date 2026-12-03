<?php

declare(strict_types=1);

namespace Cenx\Meet;

use Cenx\Audit\AuditLogger;
use Cenx\Auth\AuthService;
use Cenx\Auth\User;
use Cenx\Branding\Logo;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\View\View;
use InvalidArgumentException;

/**
 * Videokonferenzen mit Jitsi Meet: Meetings im Webclient anlegen und
 * betreten, Einladungslinks für Gäste, Firmenlogo für die Jitsi-Oberfläche.
 *
 * CENX stellt für jeden Beitritt ein Token aus, das nur für den einen Raum
 * gilt. Wer ein CENX-Konto hat, ist im Meeting Moderator; Gäste nicht.
 *
 * @phpstan-import-type Meeting from Meetings
 */
final class MeetController
{
    public function __construct(
        private readonly JitsiSettings $settings,
        private readonly Meetings $meetings,
        private readonly AuthService $auth,
        private readonly Csrf $csrf,
        private readonly View $view,
        private readonly AuditLogger $audit,
        private readonly Logo $logo,
    ) {
    }

    // ---------------------------------------------------------- Webclient-API

    public function list(Request $request, User $user): Response
    {
        if (!$this->settings->isUsable()) {
            return Response::json(['enabled' => false, 'meetings' => []]);
        }

        return Response::json([
            'enabled' => true,
            'domain' => $this->settings->domain,
            'guests' => $this->settings->guests,
            'max_participants' => $this->settings->maxParticipants,
            'meetings' => array_map(
                fn (array $m): array => $this->present($m, $request),
                $this->meetings->forOwner($user->id),
            ),
        ]);
    }

    public function create(Request $request, User $user): Response
    {
        if (!$this->settings->isUsable()) {
            return Response::json(['error' => t('Videokonferenzen sind nicht eingerichtet.')], 409);
        }
        $title = trim($request->input('title'));
        if ($title === '') {
            $title = t('Meeting von {name}', ['name' => $user->name()]);
        }
        try {
            $meeting = $this->meetings->create($title, $user->id);
        } catch (InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
        $this->audit->log($user->id, $user->username, 'meet.create', 'meeting', (string) $meeting['id'], [
            'title' => $meeting['title'],
        ], $request->clientIp());

        return Response::json(['meeting' => $this->present($meeting, $request)]);
    }

    public function delete(Request $request, User $user): Response
    {
        $meeting = $this->own($request, $user);
        if ($meeting === null) {
            return Response::json(['error' => t('Meeting nicht gefunden.')], 404);
        }
        $this->meetings->delete($meeting['id']);
        $this->audit->log($user->id, $user->username, 'meet.delete', 'meeting', (string) $meeting['id'], [
            'title' => $meeting['title'],
        ], $request->clientIp());

        return Response::json(['ok' => true]);
    }

    public function renewLink(Request $request, User $user): Response
    {
        $meeting = $this->own($request, $user);
        if ($meeting === null) {
            return Response::json(['error' => t('Meeting nicht gefunden.')], 404);
        }
        $this->meetings->renewGuestCode($meeting['id']);
        $this->audit->log(
            $user->id,
            $user->username,
            'meet.renew_link',
            'meeting',
            (string) $meeting['id'],
            [],
            $request->clientIp(),
        );

        return Response::json(['meeting' => $this->present((array) $this->meetings->find($meeting['id']), $request)]);
    }

    /**
     * Token zum Betreten. Mit Konto darf man jedes CENX-Meeting betreten, zu
     * dem man den Link hat (eigene per id, fremde über den Raumnamen).
     */
    public function join(Request $request, User $user): Response
    {
        if (!$this->settings->isUsable()) {
            return Response::json(['error' => t('Videokonferenzen sind nicht eingerichtet.')], 409);
        }
        $meeting = $request->input('room') !== ''
            ? $this->meetings->findByRoom($request->input('room'))
            : $this->own($request, $user);
        if ($meeting === null) {
            return Response::json(['error' => t('Meeting nicht gefunden.')], 404);
        }
        $this->meetings->touch($meeting['id']);

        return Response::json($this->joinData($meeting, $user->name(), true, 'cenx-' . $user->id, $user->email));
    }

    // ----------------------------------------------------- Gäste (ohne Konto)

    /**
     * GET /meet/<code>: Einladungsseite mit Namensfeld.
     */
    public function invitation(Request $request): Response
    {
        $code = substr($request->path, strlen('/meet/'));
        $meeting = $this->guestMeeting($code);
        if ($meeting === null) {
            return $this->notFound();
        }
        $user = $this->auth->user();

        return $this->page('meet/invitation', [
            'meeting' => $meeting,
            'code' => $code,
            'name' => $user?->name() ?? '',
            'error' => null,
        ]);
    }

    /**
     * POST /meet/join: Name prüfen und das Meeting im Browser öffnen.
     */
    public function guestJoin(Request $request): Response
    {
        $code = $request->input('code');
        $meeting = $this->guestMeeting($code);
        if ($meeting === null) {
            return $this->notFound();
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', $request->input('name')));
        $error = null;
        if (!$this->csrf->isValid($request->input('_csrf'))) {
            $error = t('Die Sitzung ist abgelaufen. Bitte erneut versuchen.');
        } elseif ($name === '' || mb_strlen($name) > 60) {
            $error = t('Bitte einen Namen mit höchstens 60 Zeichen eingeben.');
        }
        if ($error !== null) {
            return $this->page('meet/invitation', [
                'meeting' => $meeting,
                'code' => $code,
                'name' => $name,
                'error' => $error,
            ], 422);
        }

        // Wer angemeldet ist, kommt mit seinem Konto (als Moderator) hinein.
        $user = $this->auth->user();
        $data = $user !== null
            ? $this->joinData($meeting, $name, true, 'cenx-' . $user->id, $user->email)
            : $this->joinData($meeting, $name, false, 'guest-' . bin2hex(random_bytes(6)));
        $this->meetings->touch($meeting['id']);

        return $this->page('meet/room', ['meeting' => $meeting, 'join' => $data, 'code' => $code]);
    }

    /**
     * Dynamisches Branding für die Jitsi-Oberfläche (config.dynamicBrandingUrl):
     * dasselbe Logo wie im Webinterface und im Webclient.
     */
    public function branding(Request $request): Response
    {
        $data = ['backgroundColor' => '#1d2733'];
        if ($this->settings->branding) {
            $version = $this->logo->version();
            $query = $version !== null ? '?v=' . $version : '';
            // Über den Jitsi-Server weitergeleitet (gleicher Server): Logo ebenfalls über ihn
            $forwarded = strtolower(trim(explode(',', (string) $request->header('X-Forwarded-Host'))[0]));
            $data['logoImageUrl'] = $this->settings->domain !== '' && $forwarded === $this->settings->domain
                ? $this->settings->baseUrl() . '/' . JitsiFiles::LOGO_PATH . $query
                : $this->origin($request) . '/branding/logo' . $query;
        }

        return new Response((string) json_encode($data, JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Access-Control-Allow-Origin' => $this->settings->domain !== '' ? $this->settings->baseUrl() : '*',
            'Cache-Control' => 'public, max-age=300',
            'Vary' => 'Origin',
        ]);
    }

    /**
     * Content-Security-Policy für Seiten, die Jitsi einbetten.
     */
    public static function csp(JitsiSettings $settings, string $connect = ''): string
    {
        $jitsi = $settings->isUsable() ? ' ' . $settings->baseUrl() : '';

        return "default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; style-src 'self'; "
            . "script-src 'self'{$jitsi}; frame-src 'self'{$jitsi}; connect-src 'self'{$connect}; "
            . "worker-src 'self'; manifest-src 'self'; "
            . "frame-ancestors 'none'; form-action 'self'; base-uri 'none'";
    }

    // ------------------------------------------------------------------ intern

    /**
     * @param Meeting $meeting
     * @return array<string, mixed>
     */
    private function joinData(array $meeting, string $name, bool $moderator, string $id, string $email = ''): array
    {
        $room = Meetings::jitsiRoom($meeting['room']);

        return [
            'domain' => $this->settings->domain,
            'room' => $room,
            'title' => $meeting['title'],
            'name' => $name,
            'moderator' => $moderator,
            'jwt' => MeetingToken::issue($this->settings, $room, $name, $moderator, $id, $email),
        ];
    }

    /**
     * @param Meeting $m
     * @return array<string, mixed>
     */
    private function present(array $m, Request $request): array
    {
        return [
            'id' => $m['id'],
            'title' => $m['title'],
            'room' => $m['room'],
            'created_at' => $m['created_at'],
            'last_used_at' => $m['last_used_at'],
            'link' => $this->origin($request) . '/meet/' . $m['guest_code'],
        ];
    }

    /**
     * @return Meeting|null
     */
    private function own(Request $request, User $user): ?array
    {
        $meeting = $this->meetings->find((int) $request->input('id'));

        return $meeting !== null && $meeting['owner_user_id'] === $user->id ? $meeting : null;
    }

    /**
     * @return Meeting|null
     */
    private function guestMeeting(string $code): ?array
    {
        if (!$this->settings->isUsable()) {
            return null;
        }
        $meeting = $this->meetings->findByGuestCode($code);
        if ($meeting === null) {
            return null;
        }
        // Ohne Gastzugang gilt der Link nur für angemeldete Konten
        if (!$this->settings->guests && $this->auth->user() === null) {
            return null;
        }

        return $meeting;
    }

    private function origin(Request $request): string
    {
        $host = (string) ($request->header('Host') ?? 'localhost');
        if (!preg_match('/^[A-Za-z0-9.-]+(:[0-9]{1,5})?$|^\[[0-9a-fA-F:]+\](:[0-9]{1,5})?$/', $host)) {
            $host = 'localhost';
        }

        return 'https://' . $host;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function page(string $template, array $data, int $status = 200): Response
    {
        $html = $this->view->render($template, $data + [
            'logoVersion' => $this->logo->version(),
            'jitsiBase' => $this->settings->baseUrl(),
        ]);

        return (new Response($html, $status))
            ->withHeader('Content-Security-Policy', self::csp($this->settings))
            ->withHeader('Cache-Control', 'no-store');
    }

    private function notFound(): Response
    {
        return new Response($this->view->render('meet/invitation', [
            'meeting' => null,
            'code' => '',
            'name' => '',
            'error' => t('Diese Einladung gilt nicht mehr. Bitte die einladende Person um einen neuen Link.'),
            'logoVersion' => $this->logo->version(),
        ]), 404);
    }
}
