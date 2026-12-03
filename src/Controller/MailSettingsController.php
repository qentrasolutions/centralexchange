<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Asterisk\AsteriskConfigurator;
use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Mail\MailException;
use Cenx\Mail\Mailer;
use Cenx\Mail\MailQueue;
use Cenx\Mail\MailSettings;
use Cenx\Mail\MailTransport;
use Cenx\Mail\Message;
use Cenx\Security\SecretBox;
use Cenx\Settings\SettingsRepository;
use Cenx\View\View;
use Closure;
use InvalidArgumentException;
use Throwable;

/**
 * Einstellungen > E-Mail: SMTP-Server, Absender, Testmail und was per E-Mail
 * verschickt wird (Sprachnachrichten, verpasste Anrufe, Systembenachrichtigungen).
 */
final class MailSettingsController
{
    private const FIELDS = [
        'enabled', 'host', 'port', 'encryption', 'verify_tls', 'username', 'password', 'clear_password',
        'from_address', 'from_name', 'voicemail', 'missed_calls', 'admin_recipients', 'event_level',
    ];

    /**
     * @param (Closure(MailSettings): MailTransport)|null $transports für Tests
     */
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ?SecretBox $box,
        private readonly MailQueue $queue,
        private readonly AsteriskConfigurator $configurator,
        private readonly AuditLogger $audit,
        private readonly View $view,
        private readonly ?Closure $transports = null,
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
        ?string $notice = null,
        int $status = 200,
    ): Response {
        $current = MailSettings::load($this->settings, $this->box);
        $notice ??= match ($request->query('saved')) {
            '1' => t('Gespeichert.'),
            default => null,
        };

        return new Response($this->view->render('settings/mail', [
            'title' => t('E-Mail'),
            'input' => $input ?? self::formValues($current),
            'hasPassword' => $current->password !== '',
            'current' => $current,
            'queue' => $this->queue->status(),
            'testTo' => $request->input('test_to', $user->email),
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
        $input = [];
        foreach (self::FIELDS as $field) {
            $input[$field] = $request->input($field);
        }
        $current = MailSettings::load($this->settings, $this->box);
        try {
            $mail = MailSettings::fromInput($input, $current);
            $values = $mail->toSettings($this->box);
        } catch (InvalidArgumentException $e) {
            $input['password'] = '';

            return $this->show($request, $user, $e->getMessage(), $input, status: 422);
        }

        $before = $this->settings->all();
        $changes = [];
        foreach ($values as $name => $value) {
            $this->settings->set($name, $value);
            if ($name === 'mail_password') {
                // Das Passwort nie ins Protokoll schreiben
                if ($mail->password !== $current->password) {
                    $changes[$name] = ['changed' => true];
                }
            } elseif (($before[$name] ?? '') !== $value) {
                $changes[$name] = ['from' => $before[$name] ?? '', 'to' => $value];
            }
        }
        $ip = $request->clientIp();
        $this->audit->log($user->id, $user->username, 'settings.mail', 'settings', 'mail', $changes, $ip);

        // Absender und Versand von Sprachnachrichten stehen in voicemail.conf
        $applyError = null;
        try {
            $this->configurator->apply();
        } catch (Throwable $e) {
            $applyError = t('Gespeichert, aber die Telefonanlage konnte nicht neu geladen werden: {error}', [
                'error' => $e->getMessage(),
            ]);
        }

        if ($request->input('action') === 'test') {
            return $this->test($request, $user, $mail, $applyError);
        }
        if ($applyError !== null) {
            return $this->show($request, $user, $applyError, status: 500);
        }

        return Response::redirect('/settings/mail?saved=1');
    }

    private function test(Request $request, User $user, MailSettings $mail, ?string $applyError): Response
    {
        $to = trim($request->input('test_to'));
        if (!MailSettings::isAddress($to)) {
            return $this->show($request, $user, t('Ungültige E-Mail-Adresse: {value}', ['value' => $to]), status: 422);
        }
        $message = (new Message(
            t('Testnachricht von {app}', ['app' => $mail->fromName !== '' ? $mail->fromName : 'CENX']),
            t('Diese Testnachricht bestätigt, dass die Telefonanlage E-Mails über {host} verschicken kann.', [
                'host' => $mail->host,
            ]) . "\n\n" . t('Gesendet von {user} am {time}.', [
                'user' => $user->username,
                'time' => date('d.m.Y H:i'),
            ]) . "\n",
        ))->to($to);

        try {
            (new Mailer($mail, $this->queue, $this->transports))->sendNow($message);
        } catch (MailException $e) {
            $lines = explode("\n\n", $e->getMessage(), 2);

            return $this->show(
                $request,
                $user,
                t('Gespeichert, aber die Testnachricht konnte nicht verschickt werden: {error}', [
                    'error' => $lines[0],
                ]),
                output: $lines[1] ?? null,
                status: 502,
            );
        }
        $this->audit->log($user->id, $user->username, 'settings.mail_test', 'settings', 'mail', [
            'to' => $to,
        ], $request->clientIp());
        if ($applyError !== null) {
            return $this->show($request, $user, $applyError, status: 500);
        }

        return $this->show($request, $user, notice: t('Gespeichert. Testnachricht an {to} verschickt.', ['to' => $to]));
    }

    /**
     * @return array<string, string>
     */
    private static function formValues(MailSettings $s): array
    {
        return [
            'enabled' => $s->enabled ? '1' : '',
            'host' => $s->host,
            'port' => (string) $s->port,
            'encryption' => $s->encryption,
            'verify_tls' => $s->verifyTls ? '1' : '',
            'username' => $s->username,
            'password' => '',
            'clear_password' => '',
            'from_address' => $s->fromAddress,
            'from_name' => $s->fromName,
            'voicemail' => $s->voicemail ? '1' : '',
            'missed_calls' => $s->missedCalls ? '1' : '',
            'admin_recipients' => implode("\n", $s->adminRecipients),
            'event_level' => $s->eventLevel,
        ];
    }
}
