<?php

declare(strict_types=1);

namespace Tx9\Webclient;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Tx9\Audit\AuditLogger;
use Tx9\Auth\User;
use Tx9\Backup\Schedule;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Reception\Switchboard;
use Tx9\Reception\WakeupCalls;
use Tx9\Reception\WakeupSettings;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\FeatureCodes;

/**
 * Empfangsansicht im Webclient (/app/api/reception): Vermittlungsplatz und
 * Weckrufe. Nur für Konten mit Rolle Empfang sowie System- und Telefonie-Admins.
 */
final class ReceptionController
{
    /** @var (callable(): DateTimeImmutable)|null */
    private $clock;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Switchboard $switchboard,
        private readonly WakeupCalls $wakeups,
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit,
        ?callable $clock = null,
    ) {
        $this->clock = $clock;
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock !== null
            ? ($this->clock)()
            : new DateTimeImmutable('now', Schedule::serverTimezone());
    }

    public function state(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $all = $this->settings->all();
        $settings = WakeupSettings::fromSettings($all);
        $now = $this->now();

        return self::json([
            'calls' => $this->switchboard->calls($this->myNumber($user)),
            'wakeups' => $this->wakeups->overview($now),
            'wakeup' => [
                'snooze_minutes' => $settings->snoozeMinutes,
                'attempts' => $settings->attempts,
                'repeats' => WakeupCalls::repeatLabels(),
                'runner' => WakeupSettings::runner($all, $now->getTimestamp())['state'],
            ],
            'now' => $now->format('Y-m-d\TH:i'),
        ]);
    }

    /**
     * transfer (target), park, hangup: immer auf ein eigenes Gespräch (channel).
     */
    public function action(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $mine = $this->myNumber($user);
        if ($mine === null) {
            return self::error(t('Diesem Konto ist keine Nebenstelle zugeordnet.'));
        }
        $channel = $request->input('channel');
        $action = $request->input('action');
        try {
            match ($action) {
                'transfer' => $this->switchboard->transfer($channel, $mine, $request->input('target')),
                'park' => $this->switchboard->transfer(
                    $channel,
                    $mine,
                    FeatureCodes::fromSettings($this->settings->all())->get(FeatureCodes::PARK),
                ),
                'hangup' => $this->switchboard->hangup($channel, $mine),
                default => throw new InvalidArgumentException(t('Unbekannte Aktion.')),
            };
        } catch (InvalidArgumentException $e) {
            return self::error($e->getMessage());
        } catch (RuntimeException $e) {
            return self::error(t('Die Anlage hat abgelehnt: {reason}', ['reason' => $e->getMessage()]), 502);
        }

        return self::json(['ok' => true]);
    }

    public function saveWakeup(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        try {
            $id = $this->wakeups->create(
                (int) $request->input('extension_id'),
                $request->input('time'),
                $request->input('date'),
                $request->input('repeat') ?: 'once',
                $request->input('note'),
                $user->id,
                $this->now(),
            );
        } catch (InvalidArgumentException $e) {
            return self::error($e->getMessage());
        }
        $row = $this->wakeups->find($id) ?? [];
        $this->audit->log($user->id, $user->username, 'wakeup.create', 'wakeup_call', (string) $id, [
            'extension_id' => (int) ($row['extension_id'] ?? 0),
            'due_at' => (string) ($row['due_at'] ?? ''),
            'repeat' => (string) ($row['repeat_mode'] ?? ''),
        ], $request->clientIp());

        return self::json(['ok' => true, 'id' => $id, 'due_at' => (string) ($row['due_at'] ?? '')]);
    }

    /**
     * cancel (offener Weckruf) oder dismiss (erledigten aus der Liste nehmen).
     */
    public function wakeupAction(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $id = (int) $request->input('id');
        $ok = match ($request->input('action')) {
            'cancel' => $this->wakeups->cancel($id),
            'dismiss' => $this->wakeups->dismiss($id),
            default => false,
        };
        if (!$ok) {
            return self::error(t('Dieser Weckruf lässt sich nicht mehr ändern.'));
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'wakeup.' . $request->input('action'),
            'wakeup_call',
            (string) $id,
            [],
            $request->clientIp(),
        );

        return self::json(['ok' => true]);
    }

    private function myNumber(User $user): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT number FROM extensions WHERE user_id = ? AND enabled = 1 ORDER BY number LIMIT 1',
        );
        $stmt->execute([$user->id]);
        $number = $stmt->fetchColumn();

        return $number === false ? null : (string) $number;
    }

    private function deny(User $user): ?Response
    {
        return $user->role->canUseReception()
            ? null
            : self::error(t('Die Empfangsansicht ist der Rolle Empfang vorbehalten.'), 403);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    private static function error(string $message, int $status = 422): Response
    {
        return self::json(['error' => $message], $status);
    }
}
