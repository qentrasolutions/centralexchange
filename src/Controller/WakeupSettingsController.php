<?php

declare(strict_types=1);

namespace Tx9\Controller;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Tx9\Asterisk\AsteriskConfigurator;
use Tx9\Audit\AuditLogger;
use Tx9\Auth\Role;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Reception\WakeupSettings;
use Tx9\Settings\SettingsRepository;
use Tx9\View\View;

/**
 * Einstellungen > Weckrufe: Anrufversuche, Abstand, Schlummern, Klingeldauer
 * und Ansage. Die Weckrufe selbst stellt der Empfang im Webclient.
 */
final class WakeupSettingsController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly AsteriskConfigurator $asterisk,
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
        int $status = 200,
    ): Response {
        $all = $this->settings->all();
        $current = WakeupSettings::fromSettings($all)->toArray();
        $prompts = $this->pdo->query("SELECT id, name FROM prompts WHERE kind <> 'moh' ORDER BY name")
            ->fetchAll(PDO::FETCH_KEY_PAIR);

        return new Response($this->view->render('settings/wakeup', [
            'title' => t('Weckrufe'),
            'input' => $input ?? array_map('strval', $current),
            'labels' => WakeupSettings::labels(),
            'limits' => WakeupSettings::LIMITS,
            'prompts' => $prompts,
            'canEdit' => in_array($user->role, [Role::SystemAdmin, Role::TelephonyAdmin], true),
            'error' => $error,
            'notice' => $request->query('saved') === '1' ? t('Gespeichert.') : null,
            'runner' => WakeupSettings::runner($all),
            'cronLine' => WakeupSettings::CRON_LINE,
            'pending' => (int) $this->pdo->query(
                "SELECT COUNT(*) FROM wakeup_calls WHERE status IN ('scheduled', 'calling')",
            )->fetchColumn(),
        ], 'layout'), $status);
    }

    public function save(Request $request, User $user): Response
    {
        if (!in_array($user->role, [Role::SystemAdmin, Role::TelephonyAdmin], true)) {
            return new Response(t('Nur System- und Telefonie-Administratoren dürfen das ändern.'), 403, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }
        $input = [];
        foreach ([...array_keys(WakeupSettings::LIMITS), 'prompt_id'] as $key) {
            $input[$key] = $request->input($key);
        }
        try {
            $values = WakeupSettings::validate($input);
        } catch (InvalidArgumentException $e) {
            return $this->show($request, $user, $e->getMessage(), $input, 422);
        }
        foreach ($values as $name => $value) {
            $this->settings->set($name, $value);
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.wakeup',
            'settings',
            'wakeup',
            $values,
            $request->clientIp(),
        );
        try {
            $this->asterisk->apply();
        } catch (RuntimeException $e) {
            return $this->show(
                $request,
                $user,
                t('Gespeichert, aber: {problems}', ['problems' => 'Asterisk: ' . $e->getMessage()]),
                status: 500,
            );
        }

        return Response::redirect('/settings/wakeup?saved=1');
    }
}
