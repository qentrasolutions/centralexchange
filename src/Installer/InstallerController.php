<?php

declare(strict_types=1);

namespace Cenx\Installer;

use Cenx\Asterisk\AsteriskConfigurator;
use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\TwoFactorMode;
use Cenx\Auth\UserRepository;
use Cenx\Database\Migrator;
use Cenx\Event\EventLog;
use Cenx\Event\Severity;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Http\Session;
use Cenx\Settings\SettingsRepository;
use Cenx\I18n\Translator;
use Cenx\Telephony\ExtensionNumber;
use Cenx\Telephony\ExtensionService;
use Cenx\Telephony\TrunkService;
use Cenx\View\View;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Web-Installer (NF-BED-03): Systemprüfung, Datenbank, Admin-Konto,
 * Grundeinstellungen mit ersten Nebenstellen, optional erster SIP-Trunk,
 * Übernahme nach Asterisk.
 */
final class InstallerController
{
    private const KEY = 'installer';

    /** Reihenfolge der Schritte; die Namen übersetzt das Layout mit t(). */
    public const STEPS = [
        'check' => 'Systemprüfung',
        'admin' => 'Admin-Konto',
        'telephony' => 'Telefonanlage',
        'trunk' => 'SIP-Trunk',
        'finish' => 'Abschluss',
    ];

    public function __construct(
        private readonly InstallState $state,
        private readonly SystemCheck $checks,
        private readonly PDO $pdo,
        private readonly Session $session,
        private readonly Csrf $csrf,
        private readonly View $view,
        private readonly AsteriskConfigurator $asterisk,
        private readonly string $migrationsDir,
        private readonly Translator $translator,
    ) {
    }

    public function show(Request $request): Response
    {
        $data = $this->data();
        if (!$data['authorized']) {
            return $this->page('install/token', ['token' => $request->query('token'), 'error' => null]);
        }

        return match ($data['step']) {
            'check' => $this->page('install/check', ['checks' => $this->checks->run(), 'error' => null]),
            'admin' => $this->page('install/admin', ['error' => null, 'input' => []]),
            'telephony' => $this->page('install/telephony', ['error' => null, 'input' => []]),
            'trunk' => $this->page('install/trunk', ['error' => null, 'input' => []]),
            default => $this->page('install/finish', [
                'error' => null,
                'extensions' => $data['extensions'],
                'done' => $data['done'] ?? false,
            ]),
        };
    }

    public function token(Request $request): Response
    {
        if (!$this->csrf->isValid($request->input('_csrf')) || !$this->state->verifyToken($request->input('token'))) {
            return $this->page('install/token', [
                'token' => '',
                'error' => t('Das Token stimmt nicht. Es steht am Ende der Ausgabe von install.sh.'),
            ], 403);
        }

        $this->session->regenerate();
        $this->save(['authorized' => true, 'step' => 'check']);

        return Response::redirect('/install');
    }

    public function check(Request $request): Response
    {
        if (($guard = $this->guard($request, 'check')) !== null) {
            return $guard;
        }

        $checks = $this->checks->run();
        if (!SystemCheck::allRequiredOk($checks)) {
            return $this->page('install/check', [
                'checks' => $checks,
                'error' => t(
                    'Nicht alle Prüfungen sind bestanden. Bitte die markierten Punkte beheben und neu laden.',
                ),
            ], 422);
        }

        try {
            (new Migrator($this->pdo, $this->migrationsDir))->migrate();
        } catch (Throwable $e) {
            return $this->page('install/check', ['checks' => $checks, 'error' => $e->getMessage()], 500);
        }

        $this->advance('admin');

        return Response::redirect('/install');
    }

    public function admin(Request $request): Response
    {
        if (($guard = $this->guard($request, 'admin')) !== null) {
            return $guard;
        }

        $input = [
            'username' => trim($request->input('username')),
            'email' => trim($request->input('email')),
            'display_name' => trim($request->input('display_name')),
            'two_factor_mode' => $request->input('two_factor_mode'),
        ];
        $password = $request->input('password');
        $mode = TwoFactorMode::tryFrom($input['two_factor_mode']);

        $error = match (true) {
            !preg_match('/^[a-zA-Z0-9._-]{3,64}$/', $input['username'])
                => t('Benutzername: 3 bis 64 Zeichen, nur Buchstaben, Ziffern, Punkt, Binde- und Unterstrich.'),
            filter_var($input['email'], FILTER_VALIDATE_EMAIL) === false
                => t('Bitte eine gültige E-Mail-Adresse angeben.'),
            mb_strlen($password) < 12 => t('Das Passwort braucht mindestens 12 Zeichen.'),
            $password !== $request->input('password_confirm') => t('Die Passwörter stimmen nicht überein.'),
            $mode === null => t('Bitte eine Einstellung für den zweiten Faktor wählen.'),
            default => null,
        };
        if ($error !== null) {
            return $this->page('install/admin', ['error' => $error, 'input' => $input], 422);
        }

        $users = new UserRepository($this->pdo);
        $existing = $users->findActiveByLogin($input['username']);
        if ($existing === null) {
            $id = $users->create(
                $input['username'],
                $input['email'],
                $input['display_name'],
                $password,
                Role::SystemAdmin,
            );
        } else {
            // Schritt wiederholt (z. B. Zurück im Browser): Konto aktualisieren statt doppelt anlegen.
            $id = (int) $existing['id'];
            $users->updatePasswordHash($id, password_hash($password, PASSWORD_DEFAULT));
        }
        (new SettingsRepository($this->pdo))->set('two_factor_mode', $mode->value);
        (new AuditLogger($this->pdo))
            ->log($id, $input['username'], 'installer.admin_created', ip: $request->clientIp());

        $this->advance('telephony');

        return Response::redirect('/install');
    }

    public function telephony(Request $request): Response
    {
        if (($guard = $this->guard($request, 'telephony')) !== null) {
            return $guard;
        }

        $input = [
            'fqdn' => trim($request->input('fqdn')),
            'public_ip' => trim($request->input('public_ip')),
            'extension_length' => $request->input('extension_length', '3'),
            'max_concurrent_calls' => $request->input('max_concurrent_calls', '15'),
            'first_extension' => trim($request->input('first_extension')),
            'extension_count' => $request->input('extension_count', '5'),
        ];
        $length = (int) $input['extension_length'];
        $count = (int) $input['extension_count'];
        $first = (int) $input['first_extension'];
        $maxCalls = (int) $input['max_concurrent_calls'];

        $error = match (true) {
            $input['fqdn'] !== '' && !preg_match('/^[A-Za-z0-9.-]{1,253}$/', $input['fqdn'])
                => t('Ungültiger Hostname.'),
            $input['public_ip'] !== '' && filter_var($input['public_ip'], FILTER_VALIDATE_IP) === false
                => t('Ungültige öffentliche IP-Adresse.'),
            !in_array($length, [3, 4], true) => t('Die Kurzwahl hat 3 oder 4 Stellen.'),
            $count < 1 || $count > 50 => t('Bitte zwischen 1 und 50 Nebenstellen anlegen.'),
            $maxCalls < 1 || $maxCalls > 500 => t('Gleichzeitige Gespräche: 1 bis 500.'),
            strlen((string) $first) !== $length
                => t('Die erste Nebenstelle muss {length} Stellen haben.', ['length' => $length]),
            default => null,
        };
        if ($error !== null) {
            return $this->page('install/telephony', ['error' => $error, 'input' => $input], 422);
        }

        $settings = new SettingsRepository($this->pdo);
        $settings->set('fqdn', $input['fqdn']);
        $settings->set('public_ip', $input['public_ip']);
        $settings->set('extension_length', (string) $length);
        $settings->set('max_concurrent_calls', (string) $maxCalls);

        $service = new ExtensionService($this->pdo, $settings);
        $created = $this->data()['extensions'];
        $number = $first;
        try {
            while (count($created) < $count) {
                if (strlen((string) $number) !== $length) {
                    throw new InvalidArgumentException(
                        t('Der Nummernbereich reicht nicht für so viele Nebenstellen.'),
                    );
                }
                $candidate = (string) $number++;
                // Notrufnummern und bereits vergebene Nummern überspringen
                if (
                    in_array($candidate, ExtensionNumber::EMERGENCY_NUMBERS, true)
                    || $this->extensionExists($candidate)
                ) {
                    continue;
                }
                $created[] = $service->create($candidate, t('Nebenstelle {number}', ['number' => $candidate]));
            }
        } catch (InvalidArgumentException $e) {
            $this->save(['extensions' => $created]);

            return $this->page('install/telephony', ['error' => $e->getMessage(), 'input' => $input], 422);
        }

        $this->save(['extensions' => $created]);
        $this->advance('trunk');

        return Response::redirect('/install');
    }

    public function trunk(Request $request): Response
    {
        if (($guard = $this->guard($request, 'trunk')) !== null) {
            return $guard;
        }

        if ($request->input('skip') !== '1') {
            $input = [
                'name' => $request->input('name'),
                'provider' => $request->input('provider'),
                'host' => $request->input('host'),
                'port' => $request->input('port', '5060'),
                'transport' => $request->input('transport', 'udp'),
                'auth_mode' => $request->input('auth_mode', 'register'),
                'username' => $request->input('username'),
                'secret' => $request->input('secret'),
                'caller_id_number' => $request->input('caller_id_number'),
                'numbers' => $request->input('numbers'),
                'is_emergency_trunk' => '1',
            ];
            $first = $this->data()['extensions'][0]['id'] ?? null;
            try {
                (new TrunkService($this->pdo))->create(
                    $input,
                    preg_split('/[,;\n]+/', $input['numbers']) ?: [],
                    $first === null ? null : (int) $first,
                );
            } catch (InvalidArgumentException $e) {
                unset($input['secret']);

                return $this->page('install/trunk', ['error' => $e->getMessage(), 'input' => $input], 422);
            }
        }

        $this->advance('finish');

        return Response::redirect('/install');
    }

    public function finish(Request $request): Response
    {
        if (($guard = $this->guard($request, 'finish')) !== null) {
            return $guard;
        }

        $data = $this->data();
        try {
            $this->asterisk->apply(true);
        } catch (Throwable $e) {
            return $this->page('install/finish', [
                'error' => t('Asterisk konnte nicht übernommen werden: {error}', ['error' => $e->getMessage()]),
                'extensions' => $data['extensions'],
                'done' => false,
            ], 500);
        }

        // Die Sprache der Einrichtung wird Standardsprache der Anlage (F-ADM-08)
        (new SettingsRepository($this->pdo))->set('default_language', $this->translator->locale());
        $this->state->complete();
        (new EventLog($this->pdo))->record(Severity::Info, 'Installer', 'CENX-0002', 'Ersteinrichtung abgeschlossen.');

        // Zugangsdaten noch einmal zeigen, dann ist der Installer weg.
        $response = $this->page('install/finish', [
            'error' => null,
            'extensions' => $data['extensions'],
            'done' => true,
        ]);
        $this->session->remove(self::KEY);

        return $response;
    }

    /**
     * Gemeinsame Prüfung für alle POST-Schritte.
     */
    private function guard(Request $request, string $step): ?Response
    {
        $data = $this->data();
        if (!$data['authorized'] || !$this->csrf->isValid($request->input('_csrf'))) {
            return Response::redirect('/install');
        }
        if ($data['step'] !== $step) {
            return Response::redirect('/install');
        }

        return null;
    }

    private function extensionExists(string $number): bool
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM extensions WHERE number = ?');
        $statement->execute([$number]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function advance(string $step): void
    {
        $this->save(['step' => $step]);
    }

    /**
     * @return array{authorized: bool, step: string, extensions: list<array<string, mixed>>, done?: bool}
     */
    private function data(): array
    {
        $data = $this->session->get(self::KEY);

        return (is_array($data) ? $data : []) + ['authorized' => false, 'step' => 'check', 'extensions' => []];
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function save(array $changes): void
    {
        $this->session->set(self::KEY, $changes + $this->data());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function page(string $template, array $data, int $status = 200): Response
    {
        $step = $this->data()['step'];

        return new Response($this->view->render($template, $data + [
            'title' => t('Einrichtung'),
            'steps' => self::STEPS,
            'keepQuery' => $template === 'install/token' ? ['token' => (string) ($data['token'] ?? '')] : [],
            'currentStep' => $data['done'] ?? false ? 'done' : $step,
        ], 'install/layout'), $status);
    }
}
