<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Network\Firewall\CheckSettings;
use Cenx\Network\Firewall\FirewallCheck;
use Cenx\Network\Firewall\Report;
use Cenx\Security\SecretBox;
use Cenx\Settings\SettingsRepository;
use Cenx\View\View;
use InvalidArgumentException;

/**
 * Einstellungen > Firewall-Prüfung: Ist die Anlage von außen richtig erreichbar?
 *
 * Öffentliche Adresse und NAT prüft der Server selbst über STUN. Ports von
 * außen und SIP-ALG prüft die Gegenstelle bin/cenx-firewall-probe, die der
 * Administrator auf einem Rechner außerhalb des eigenen Netzes startet.
 */
final class FirewallCheckController
{
    /**
     * @param \Closure(): FirewallCheck $checker
     */
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ?SecretBox $box,
        private readonly \Closure $checker,
        private readonly AuditLogger $audit,
        private readonly View $view,
        private readonly string $probeScript,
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
        ?Report $report = null,
        ?string $newToken = null,
        int $status = 200,
    ): Response {
        $current = CheckSettings::fromSettings($this->settings->all(), $this->box);

        return new Response($this->view->render('settings/firewall-check', [
            'title' => t('Firewall-Prüfung'),
            'input' => $input ?? [
                'stun_servers' => implode("\n", $current->stunServers),
                'probe_url' => $current->probeUrl,
                'probe_sip_port' => (string) $current->probeSipPort,
            ],
            'hasToken' => $current->probeToken !== '',
            'probeConfigured' => $current->probeConfigured(),
            'canEdit' => $user->role === Role::SystemAdmin && $this->box !== null,
            'error' => $error,
            'notice' => $request->query('saved') === '1' ? t('Gespeichert.') : null,
            'newToken' => $newToken,
            'report' => $report,
        ], 'layout'), $status);
    }

    public function save(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin || $this->box === null) {
            return new Response(t('Nur Systemadministratoren dürfen das ändern.'), 403, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }
        $input = [];
        foreach (['stun_servers', 'probe_url', 'probe_token', 'probe_sip_port'] as $field) {
            $input[$field] = $request->input($field);
        }
        $current = CheckSettings::fromSettings($this->settings->all(), $this->box);
        $newToken = null;
        if (trim($input['probe_url']) !== '' && trim($input['probe_token']) === '' && $current->probeToken === '') {
            $newToken = bin2hex(random_bytes(24));
            $input['probe_token'] = $newToken;
        }
        try {
            $check = CheckSettings::fromInput($input, $current->probeToken);
        } catch (InvalidArgumentException $e) {
            unset($input['probe_token']);

            return $this->show($request, $user, $e->getMessage(), $input, status: 422);
        }

        $before = $this->settings->all();
        $changes = [];
        $values = $check->toSettings($this->box);
        if ($check->probeToken !== '' && $check->probeToken === $current->probeToken) {
            // Unverändert: nicht neu verschlüsseln, sonst stünde bei jedem Speichern eine Änderung im Protokoll
            $values['firewall_probe_token'] = $before['firewall_probe_token'] ?? $values['firewall_probe_token'];
        }
        foreach ($values as $name => $value) {
            $this->settings->set($name, $value);
            if (($before[$name] ?? '') !== $value) {
                // Den Schlüssel nie ins Protokoll schreiben
                $changes[$name] = $name === 'firewall_probe_token'
                    ? ['changed' => true]
                    : ['from' => $before[$name] ?? '', 'to' => $value];
            }
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.firewall_check',
            'settings',
            'firewall_check',
            $changes,
            $request->clientIp(),
        );
        if ($newToken !== null) {
            return $this->show($request, $user, newToken: $newToken);
        }

        return Response::redirect('/settings/firewall-check?saved=1');
    }

    public function run(Request $request, User $user): Response
    {
        @set_time_limit(180);
        $settings = $this->settings->all();
        $report = ($this->checker)()->run($settings, CheckSettings::fromSettings($settings, $this->box));
        $this->audit->log(
            $user->id,
            $user->username,
            'network.firewall_check',
            'settings',
            'firewall_check',
            ['result' => $report->overall->value],
            $request->clientIp(),
        );

        return $this->show($request, $user, report: $report);
    }

    /** Das Prüfskript zum Herunterladen, damit es auf den fremden Rechner kopiert werden kann. */
    public function probeScript(Request $request, User $user): Response
    {
        $script = @file_get_contents($this->probeScript);
        if ($script === false) {
            return new Response(t('Prüfskript nicht gefunden.'), 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return new Response($script, 200, [
            'Content-Type' => 'text/x-php; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="cenx-firewall-probe"',
        ]);
    }
}
