<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Audit\AuditLogger;
use Cenx\Auth\User;
use Cenx\Dashboard\DashboardService;
use Cenx\Event\EventLog;
use Cenx\Event\Severity;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Http\Session;
use Cenx\View\View;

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

        return Response::json([
            'snapshot' => $this->snapshot(),
            'events' => $this->events->latest(50, $severity),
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
            'CENX-1001',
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
