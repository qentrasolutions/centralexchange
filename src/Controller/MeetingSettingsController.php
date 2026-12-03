<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Meet\JitsiSettings;
use Cenx\Network\NetworkSettings;
use Cenx\Security\SecretBox;
use Cenx\Settings\SettingsRepository;
use Cenx\System\SystemCommand;
use Cenx\System\SystemRunner;
use Cenx\View\View;
use InvalidArgumentException;
use Throwable;

/**
 * Einstellungen > Videokonferenzen: Jitsi Meet für Meetings bis 12 Personen.
 *
 * Läuft Jitsi auf demselben Server (install.sh), übernimmt der Helper
 * bin/cenx-system die Werte in Prosody, Videobridge und Weboberfläche. Für
 * einen eigenen Jitsi-Server genügen Adresse, App-ID und Token-Geheimnis.
 */
final class MeetingSettingsController
{
    private const FIELDS = [
        'enabled', 'domain', 'app_id', 'app_secret', 'max_participants', 'guests', 'branding', 'jvb_port',
    ];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        private readonly SettingsRepository $settings,
        private readonly ?SecretBox $box,
        private readonly SystemRunner $system,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    /**
     * @param array<string, string>|null $input
     */
    public function show(
        Request $request,
        User $user,
        ?string $error = null,
        ?array $input = null,
        ?string $output = null,
        int $status = 200,
    ): Response {
        $current = JitsiSettings::load($this->config, $this->settings, $this->box);
        $notice = match ($request->query('saved')) {
            '1' => t('Gespeichert und angewendet.'),
            default => null,
        };

        return new Response($this->view->render('settings/meetings', [
            'title' => t('Videokonferenzen'),
            'input' => $input ?? self::formValues($current),
            'hasSecret' => $current->appSecret !== '',
            'current' => $current,
            ...$this->jitsiStatus(),
            'canEdit' => $user->role === Role::SystemAdmin,
            'error' => $error,
            'output' => $output,
            'notice' => $notice,
        ], 'layout'), $status);
    }

    public function save(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return ModuleController::forbidden();
        }
        if ($this->box === null) {
            $error = t('Der Anwendungsschlüssel (app_key) fehlt in config.php.');

            return $this->show($request, $user, $error, status: 500);
        }

        $input = [];
        foreach (self::FIELDS as $field) {
            $input[$field] = $request->input($field);
        }
        if ($request->input('new_secret') === '1') {
            $input['app_secret'] = bin2hex(random_bytes(32));
        }
        $current = JitsiSettings::load($this->config, $this->settings, $this->box);
        try {
            $jitsi = JitsiSettings::fromInput($input, $current);
            $this->checkPorts($jitsi);
        } catch (InvalidArgumentException $e) {
            $input['app_secret'] = '';

            return $this->show($request, $user, $e->getMessage(), $input, status: 422);
        }

        $before = $this->settings->all();
        $values = $jitsi->toSettings($this->box);
        foreach ($values as $name => $value) {
            $this->settings->set($name, $value);
        }

        $changes = [];
        foreach ($values as $name => $value) {
            if (($before[$name] ?? '') !== $value) {
                // Das Geheimnis nie ins Protokoll schreiben
                $changes[$name] = $name === 'jitsi_app_secret'
                    ? ['changed' => true]
                    : ['from' => $before[$name] ?? '', 'to' => $value];
            }
        }
        $ip = $request->clientIp();
        $this->audit->log($user->id, $user->username, 'settings.meetings', 'settings', 'meetings', $changes, $ip);

        $result = $this->system->run(SystemCommand::JitsiApply);
        if (!$result->ok()) {
            return $this->show(
                $request,
                $user,
                t('Gespeichert, aber Jitsi auf diesem Server konnte nicht angepasst werden.'),
                output: $result->tail(),
                status: 500,
            );
        }

        return Response::redirect('/settings/meetings?saved=1');
    }

    /**
     * Medien-Port der Videobridge darf nicht im RTP-Bereich von Asterisk liegen.
     */
    private function checkPorts(JitsiSettings $jitsi): void
    {
        try {
            $network = NetworkSettings::fromSettings($this->settings->all());
        } catch (InvalidArgumentException) {
            return;
        }
        if ($jitsi->jvbPort >= $network->rtpStart && $jitsi->jvbPort <= $network->rtpEnd) {
            throw new InvalidArgumentException(t(
                'Der Medien-Port {port} liegt im RTP-Bereich der Telefonanlage ({start}–{end}).',
                ['port' => $jitsi->jvbPort, 'start' => $network->rtpStart, 'end' => $network->rtpEnd],
            ));
        }
        if ($jitsi->jvbPort === $network->sshPort) {
            throw new InvalidArgumentException(
                t('Der Medien-Port der Videobridge muss zwischen 1024 und 65535 liegen und frei sein.'),
            );
        }
    }

    /**
     * Ist Jitsi auf diesem Server installiert (local, null = unbekannt), und
     * nimmt Prosody die Tokens von CENX an (tokenProblems, null = nicht geprüft)?
     *
     * @return array{local: bool|null, tokenProblems: list<string>|null}
     */
    private function jitsiStatus(): array
    {
        try {
            $result = $this->system->run(SystemCommand::Status);
        } catch (Throwable) {
            return ['local' => null, 'tokenProblems' => null];
        }
        $data = $result->ok() ? json_decode($result->output, true) : null;
        $problems = is_array($data) && is_array($data['jitsi_token'] ?? null)
            ? array_values(array_filter($data['jitsi_token'], 'is_string'))
            : null;

        return [
            'local' => is_array($data) && array_key_exists('jitsi', $data) ? (bool) $data['jitsi'] : null,
            'tokenProblems' => $problems,
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function formValues(JitsiSettings $s): array
    {
        return [
            'enabled' => $s->enabled ? '1' : '',
            'domain' => $s->domain,
            'app_id' => $s->appId,
            'app_secret' => '',
            'max_participants' => (string) $s->maxParticipants,
            'guests' => $s->guests ? '1' : '',
            'branding' => $s->branding ? '1' : '',
            'jvb_port' => (string) $s->jvbPort,
        ];
    }
}
