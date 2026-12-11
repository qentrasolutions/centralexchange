<?php

declare(strict_types=1);

namespace Tx9\Controller;

use Tx9\Admin\Modules\QueuesModule;
use Tx9\Audit\AuditLogger;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Pbx\PbxEngine;
use Tx9\Telephony\QueueCallbacks;
use Tx9\View\View;
use PDO;
use RuntimeException;

/**
 * Live-Ansicht der Warteschlangen (F-CC-03): Wartende mit Position und Wartezeit,
 * Rückrufe mit Status, Agenten mit Zustand. Teamleitungen pausieren Agenten und
 * brechen Rückrufe ab oder starten sie neu. Die Seite lädt den Inhalt alle paar
 * Sekunden als fertiges HTML nach (?partial=1).
 */
final class QueueLiveController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly PbxEngine $engine,
        private readonly QueueCallbacks $callbacks,
        private readonly QueuesModule $module,
        private readonly ModuleController $modules,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    /**
     * Gerätezustand von Asterisk (AST_DEVICE_*) als Text und Farbe.
     *
     * @return array{0: string, 1: string}
     */
    public static function agentState(string $status, bool $paused): array
    {
        if ($paused) {
            return [t('Pause'), 'warning'];
        }

        return match ($status) {
            '1' => [t('frei'), 'ok'],
            '2', '3' => [t('im Gespräch'), 'info'],
            '6', '7' => [t('klingelt'), 'info'],
            '8' => [t('hält ein Gespräch'), 'info'],
            '4', '5' => [t('nicht erreichbar'), 'error'],
            default => [t('unbekannt'), 'unknown'],
        };
    }

    public function show(Request $request, User $user): Response
    {
        $data = $this->data((int) $request->query('queue'));
        if ($request->query('partial') === '1') {
            return Response::json(['html' => $this->view->partial('queues/live-content', $data)])
                ->withHeader('Cache-Control', 'no-store');
        }

        return new Response($this->view->render('queues/live', [
            'title' => t('Live-Ansicht'),
            'module' => $this->module,
        ] + $data + $this->modules->flash(), 'layout'));
    }

    /**
     * @return array<string, mixed>
     */
    private function data(int $filter): array
    {
        $now = time();
        $queues = $this->pdo->query(
            'SELECT id, name, number, callback_enabled, callback_key FROM queues ORDER BY name',
        )->fetchAll();
        $names = $this->pdo->query('SELECT number, display_name FROM extensions')->fetchAll(PDO::FETCH_KEY_PAIR);
        $live = $this->engine->queues();
        $connected = $this->engine->status()->connected;
        $callbacks = $this->callbacks->overview($now, $filter > 0 ? $filter : null);
        $open = [];
        foreach ($callbacks as $row) {
            if ($row['open']) {
                $open[$row['queue_id']] = ($open[$row['queue_id']] ?? 0) + 1;
            }
        }
        $cards = [];
        foreach ($queues as $queue) {
            $id = (int) $queue['id'];
            if ($filter > 0 && $filter !== $id) {
                continue;
            }
            $state = $live['tx9-queue-' . $id] ?? null;
            $callers = [];
            foreach ($state['callers'] ?? [] as $caller) {
                // Platzhalter eines Rückrufs: Local/<rückruf>-<platz>-<nummer>@tx9-qcb-wait-<id>
                $isCallback = preg_match('#^Local/(\d+)-\d+-(\d+)@tx9-qcb-wait-#', $caller['channel'], $m) === 1;
                $callers[] = $caller + [
                    'callback' => $isCallback,
                    'display' => $isCallback ? $m[2] : ($caller['number'] !== '' ? $caller['number'] : t('unbekannt')),
                    'label' => $isCallback ? t('Rückruf') : $caller['name'],
                ];
            }
            $agents = [];
            foreach ($state['agents'] ?? [] as $agent) {
                [$label, $tone] = self::agentState($agent['status'], $agent['paused']);
                $agents[] = $agent + [
                    'display_name' => (string) ($names[$agent['name']] ?? ''),
                    'state' => $label,
                    'tone' => $tone,
                ];
            }
            usort($agents, static fn (array $a, array $b): int => strnatcmp($a['name'], $b['name']));
            $free = count(array_filter(
                $agents,
                static fn (array $a): bool => $a['status'] === '1' && !$a['paused'],
            ));
            $cards[] = [
                'id' => $id,
                'name' => (string) $queue['name'],
                'number' => (string) $queue['number'],
                'callback' => (int) $queue['callback_enabled'] === 1,
                'callback_key' => (string) $queue['callback_key'],
                'live' => $state !== null,
                'waiting' => count($callers) > 0 ? count($callers) : (int) ($state['waiting'] ?? 0),
                'longest_wait' => (int) ($state['longest_wait'] ?? 0),
                'holdtime' => (int) ($state['holdtime'] ?? 0),
                'completed' => (int) ($state['completed'] ?? 0),
                'abandoned' => (int) ($state['abandoned'] ?? 0),
                'free' => $free,
                'agents' => $agents,
                'callers' => $callers,
                'open_callbacks' => $open[$id] ?? 0,
            ];
        }

        return [
            'cards' => $cards,
            'callbacks' => $callbacks,
            'connected' => $connected,
            'filter' => $filter,
            'queueNames' => array_column($queues, 'name', 'id'),
            'updated' => $now,
        ];
    }

    public function action(Request $request, User $user): Response
    {
        $back = '/queues/live' . ((int) $request->input('queue') > 0 ? '?queue=' . (int) $request->input('queue') : '');
        $action = $request->input('action');
        try {
            switch ($action) {
                case 'cancel':
                case 'retry':
                    $id = (int) $request->input('id');
                    $ok = $action === 'cancel' ? $this->callbacks->cancel($id) : $this->callbacks->retryNow($id);
                    if (!$ok) {
                        throw new RuntimeException(t('Dieser Rückruf lässt sich gerade nicht ändern.'));
                    }
                    $this->audit->log(
                        $user->id,
                        $user->username,
                        'queue.callback_' . $action,
                        'queue_callback',
                        (string) $id,
                        [],
                        $request->clientIp(),
                    );
                    $this->modules->setFlash($action === 'cancel'
                        ? t('Der Rückruf wurde abgebrochen.')
                        : t('Der Rückruf wird gleich erneut versucht.'));
                    break;
                case 'pause':
                case 'unpause':
                    $queueId = (int) $request->input('queue_id');
                    $agent = (string) preg_replace('/[^0-9]/', '', $request->input('agent'));
                    if ($agent === '' || $queueId <= 0) {
                        throw new RuntimeException(t('Agent nicht gefunden.'));
                    }
                    $this->engine->queuePause(
                        'tx9-queue-' . $queueId,
                        "Local/{$agent}@tx9-agent/n",
                        $action === 'pause',
                        $action === 'pause' ? t('Teamleitung') : '',
                    );
                    $this->audit->log(
                        $user->id,
                        $user->username,
                        'queue.agent_' . $action,
                        'queue',
                        (string) $queueId,
                        ['extension' => $agent],
                        $request->clientIp(),
                    );
                    $this->modules->setFlash($action === 'pause'
                        ? t('{agent} ist pausiert und bekommt keine Anrufe dieser Schlange.', ['agent' => $agent])
                        : t('{agent} bekommt wieder Anrufe.', ['agent' => $agent]));
                    break;
                default:
                    throw new RuntimeException(t('Unbekannte Aktion.'));
            }
        } catch (RuntimeException $e) {
            $this->modules->setFlash(null, $e->getMessage());
        }

        return Response::redirect($back);
    }
}
