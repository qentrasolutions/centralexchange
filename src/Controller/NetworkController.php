<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Asterisk\AsteriskConfigurator;
use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Network\NetworkSettings;
use Cenx\Settings\SettingsRepository;
use Cenx\System\SystemCommand;
use Cenx\System\SystemRunner;
use Cenx\View\View;
use InvalidArgumentException;
use RuntimeException;

/**
 * Einstellungen > Netzwerk und Firewall: NAT für Telefone von außen (S-03),
 * RTP-Ports, Firewall (ufw) und Sperre nach Fehlversuchen (fail2ban).
 */
final class NetworkController
{
    private const FIELDS = [
        'external_address', 'local_nets', 'rtp_start', 'rtp_end', 'firewall_enabled', 'ssh_port',
        'admin_nets', 'sip_nets', 'fail2ban_enabled', 'max_retry', 'ban_minutes', 'ignore_nets',
        'sip_port', 'sip_tls_port',
    ];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly AsteriskConfigurator $asterisk,
        private readonly SystemRunner $system,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    /**
     * @param array<string, string>|null $input Formularwerte nach einem Fehler
     */
    public function show(
        Request $request,
        User $user,
        ?string $error = null,
        ?array $input = null,
        ?string $output = null,
        int $status = 200,
    ): Response {
        try {
            $current = NetworkSettings::fromSettings($this->settings->all());
        } catch (InvalidArgumentException) {
            $current = new NetworkSettings();
        }

        return new Response($this->view->render('settings/network', [
            'title' => t('Netzwerk und Server-Firewall'),
            'input' => $input ?? self::formValues($current),
            'canEdit' => $user->role === Role::SystemAdmin,
            'error' => $error,
            'output' => $output,
            'notice' => $request->query('saved') === '1' ? t('Gespeichert und angewendet.') : null,
            'status' => $this->status(),
            'clientIp' => $request->clientIp(),
        ], 'layout'), $status);
    }

    public function save(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return new Response(t('Nur Systemadministratoren dürfen das ändern.'), 403, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }

        $input = [];
        foreach (self::FIELDS as $field) {
            $input[$field] = $request->input($field);
        }
        try {
            $network = NetworkSettings::fromInput($input);
        } catch (InvalidArgumentException $e) {
            return $this->show($request, $user, $e->getMessage(), $input, status: 422);
        }

        $ip = $request->clientIp();
        if (!self::isLoopback($ip) && !$network->adminReachableFrom($ip)) {
            return $this->show($request, $user, t(
                'Deine Adresse {ip} ist in „Webinterface erreichbar aus“ nicht enthalten. '
                . 'Du würdest dich aussperren. Bitte das eigene Netz ergänzen.',
                ['ip' => $ip],
            ), $input, status: 422);
        }

        $before = $this->settings->all();
        foreach ($network->toSettings() as $name => $value) {
            $this->settings->set($name, $value);
        }
        $changes = [];
        foreach ($network->toSettings() as $name => $value) {
            if (($before[$name] ?? '') !== $value) {
                $changes[$name] = ['from' => $before[$name] ?? '', 'to' => $value];
            }
        }
        $this->audit->log($user->id, $user->username, 'settings.network', 'settings', 'network', $changes, $ip);

        $problems = [];
        try {
            $this->asterisk->apply();
        } catch (RuntimeException $e) {
            $problems[] = 'Asterisk: ' . $e->getMessage();
        }
        $result = $this->system->run(SystemCommand::NetworkApply);
        if (!$result->ok()) {
            $problems[] = t('Firewall und fail2ban konnten nicht angewendet werden.');
        }

        if ($problems !== []) {
            return $this->show(
                $request,
                $user,
                t('Gespeichert, aber: {problems}', ['problems' => implode(' ', $problems)]),
                output: $result->ok() ? null : $result->tail(),
                status: 500,
            );
        }

        return Response::redirect('/settings/network?saved=1');
    }

    /**
     * @return array<string, string>
     */
    private static function formValues(NetworkSettings $s): array
    {
        $join = static fn (array $nets): string => implode("\n", array_map('strval', $nets));

        return [
            'external_address' => $s->externalAddress,
            'local_nets' => $join($s->localNets),
            'rtp_start' => (string) $s->rtpStart,
            'rtp_end' => (string) $s->rtpEnd,
            'firewall_enabled' => $s->firewallEnabled ? '1' : '',
            'ssh_port' => (string) $s->sshPort,
            'admin_nets' => $join($s->adminNets),
            'sip_nets' => $join($s->sipNets),
            'fail2ban_enabled' => $s->fail2banEnabled ? '1' : '',
            'max_retry' => (string) $s->maxRetry,
            'ban_minutes' => (string) $s->banMinutes,
            'ignore_nets' => $join($s->ignoreNets),
            'sip_port' => (string) $s->sipPort,
            'sip_tls_port' => (string) $s->sipTlsPort,
        ];
    }

    /**
     * @return array{ufw: string, fail2ban: bool, banned: int|null}|null
     */
    private function status(): ?array
    {
        $result = $this->system->run(SystemCommand::Status);
        $data = $result->ok() ? json_decode($result->output, true) : null;
        if (!is_array($data)) {
            return null;
        }

        return [
            'ufw' => (string) ($data['ufw'] ?? 'missing'),
            'fail2ban' => (bool) ($data['fail2ban'] ?? false),
            'banned' => isset($data['banned']) ? (int) $data['banned'] : null,
        ];
    }

    private static function isLoopback(string $ip): bool
    {
        return $ip === '::1' || str_starts_with($ip, '127.');
    }
}
