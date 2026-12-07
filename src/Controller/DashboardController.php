<?php

declare(strict_types=1);

namespace Tx9\Controller;

use Tx9\Audit\AuditLogger;
use Tx9\Auth\User;
use Tx9\Dashboard\DashboardService;
use Tx9\Event\EventLog;
use Tx9\Event\Severity;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Http\Session;
use Tx9\View\View;

final class DashboardController
{
    private const CPU_SAMPLE_KEY = 'dashboard_cpu_sample';

    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly EventLog $events,
        private readonly AuditLogger $audit,
        private readonly Session $session,
        private readonly View $view,
    ) {
    }

    public function show(Request $request, User $user): Response
    {
        return new Response($this->view->render('dashboard', [
            'title' => t('Dashboard'),
            'snapshot' => $this->snapshot(),
            'events' => $this->events->latest(50),
        ], 'layout'));
    }

    public function api(Request $request, User $user): Response
    {
        $severity = Severity::tryFrom($request->query('severity'));

        $snapshot = $this->snapshot();

        return Response::json([
            'snapshot' => $snapshot,
            'events' => $this->events->latest(50, $severity),
            // Kacheln mit Diagrammen kommen fertig gerendert, damit Seite und Aktualisierung gleich aussehen
            'widgets' => [
                'phones' => $this->view->partial('partials/health-phones', ['phones' => $snapshot['health']['phones']]),
                'nodes' => $this->view->partial('partials/health-nodes', ['nodes' => $snapshot['health']['nodes']]),
            ],
        ]);
    }

    public function clearEvents(Request $request, User $user): Response
    {
        $deleted = $this->events->clear();
        $this->audit->log($user->id, $user->username, 'event_log.clear', 'event_log', null, [
            'deleted' => $deleted,
        ], $request->clientIp());
        $this->events->record(
            Severity::Info,
            'Webinterface',
            'TX9-1001',
            "Ereignisprotokoll von {$user->username} bereinigt.",
        );

        return Response::redirect('/');
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        $previous = $this->session->get(self::CPU_SAMPLE_KEY);
        $snapshot = $this->dashboard->snapshot(is_array($previous) ? $previous : null);
        $this->session->set(self::CPU_SAMPLE_KEY, $snapshot['_cpu_sample']);
        unset($snapshot['_cpu_sample']);

        return $snapshot;
    }
}
