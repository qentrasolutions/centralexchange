<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Certificate\CertificateInfo;
use Cenx\Certificate\Domain;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Settings\SettingsRepository;
use Cenx\System\SystemCommand;
use Cenx\System\SystemRunner;
use Cenx\View\View;
use Closure;
use InvalidArgumentException;

/**
 * Einstellungen > Zertifikat: Domain eintragen, Zertifikat bei Let's Encrypt
 * holen (NF-SEC-01, NF-SEC-06). Die Erneuerung übernimmt certbot.timer, der
 * Deploy-Hook setzt das neue Zertifikat in Apache und Asterisk ein.
 */
final class CertificateController
{
    /** @var Closure(string): list<string> */
    private readonly Closure $resolve;

    /**
     * @param (Closure(string): list<string>)|null $resolve Domain => IP-Adressen (für Tests ersetzbar)
     */
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly SystemRunner $system,
        private readonly AuditLogger $audit,
        private readonly View $view,
        private readonly string $certificateFile,
        ?Closure $resolve = null,
    ) {
        $this->resolve = $resolve ?? static function (string $domain): array {
            $records = @dns_get_record($domain, DNS_A | DNS_AAAA) ?: [];
            $ips = [];
            foreach ($records as $record) {
                $ips[] = (string) ($record['ip'] ?? $record['ipv6'] ?? '');
            }

            return array_values(array_filter($ips));
        };
    }

    /**
     * @param array{domain: string, email: string}|null $input
     */
    public function show(
        Request $request,
        User $user,
        ?string $error = null,
        ?array $input = null,
        ?string $output = null,
        int $status = 200,
    ): Response {
        $domain = $input['domain'] ?? $this->settings->get('fqdn');
        $publicIp = $this->settings->get('public_ip');
        $resolved = [];
        try {
            $resolved = ($this->resolve)(Domain::normalize($domain));
        } catch (InvalidArgumentException) {
            // Noch keine gültige Domain eingetragen: nichts nachzuschlagen.
        }
        $state = $this->status();

        return new Response($this->view->render('settings/certificate', [
            'title' => t('Zertifikat'),
            'domain' => $domain,
            'email' => $input['email'] ?? $this->settings->get('acme_email'),
            'certificate' => CertificateInfo::fromFile($this->certificateFile),
            'resolved' => $resolved,
            'publicIp' => $publicIp,
            'renewalTimer' => $state['renewal_timer'] ?? null,
            'canEdit' => $user->role === Role::SystemAdmin,
            'error' => $error,
            'output' => $output,
            'notice' => $request->query('issued') === '1'
                ? t('Zertifikat ausgestellt und eingesetzt. SIP über TLS nutzt es nach dem Neustart von Asterisk.')
                : ($request->query('saved') === '1' ? t('Gespeichert.') : null),
        ], 'layout'), $status);
    }

    public function save(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return new Response(t('Nur Systemadministratoren dürfen das ändern.'), 403, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }

        $input = ['domain' => trim($request->input('domain')), 'email' => trim($request->input('email'))];
        try {
            $domain = Domain::normalize($input['domain']);
            $email = Domain::email($input['email']);
        } catch (InvalidArgumentException $e) {
            return $this->show($request, $user, $e->getMessage(), $input, status: 422);
        }

        $old = ['domain' => $this->settings->get('fqdn'), 'email' => $this->settings->get('acme_email')];
        $this->settings->set('fqdn', $domain);
        $this->settings->set('acme_email', $email);
        $issue = $request->input('action') === 'issue';
        $this->audit->log(
            $user->id,
            $user->username,
            $issue ? 'certificate.issue' : 'certificate.settings',
            'settings',
            'certificate',
            ['from' => $old, 'to' => ['domain' => $domain, 'email' => $email]],
            $request->clientIp(),
        );

        if (!$issue) {
            return Response::redirect('/settings/certificate?saved=1');
        }

        $result = $this->system->run(SystemCommand::CertificateIssue);
        if (!$result->ok()) {
            return $this->show(
                $request,
                $user,
                t(
                    'Let\'s Encrypt hat kein Zertifikat ausgestellt. Häufigste Ursachen: '
                    . 'Der DNS-Eintrag zeigt nicht auf diesen Server, oder Port 80 ist von außen '
                    . 'nicht erreichbar (Router-Weiterleitung, Firewall).',
                ),
                output: $result->tail(20),
                status: 502,
            );
        }

        return Response::redirect('/settings/certificate?issued=1');
    }

    /**
     * @return array<string, mixed>
     */
    private function status(): array
    {
        $result = $this->system->run(SystemCommand::Status);
        $data = $result->ok() ? json_decode($result->output, true) : null;

        return is_array($data) ? $data : [];
    }
}
