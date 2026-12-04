<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Asterisk\AsteriskConfigurator;
use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Mesh\MeshService;
use Cenx\Mesh\MeshSettings;
use Cenx\Settings\SettingsRepository;
use Cenx\View\View;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Knotenverbund (Lastenheft M-KNO-08): Einstellungen dieses Knotens,
 * Übersicht aller Knoten mit Erreichbarkeit, Weg, Laufzeit und Verlust, und
 * die Schnittstelle /mesh/v1/*, über die die Knoten miteinander sprechen.
 */
final class MeshController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly MeshService $mesh,
        private readonly AsteriskConfigurator $asterisk,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    // ------------------------------------------------- Schnittstelle der Knoten

    public function hello(Request $request): Response
    {
        return $this->api(fn (): string => $this->mesh->handleHello($request->body()));
    }

    public function pull(Request $request): Response
    {
        return $this->api(fn (): string => $this->mesh->handlePull($request->body()));
    }

    /**
     * @param callable(): string $handler
     */
    private function api(callable $handler): Response
    {
        try {
            $body = $handler();
        } catch (Throwable $e) {
            return new Response($e->getMessage(), 403, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return new Response($body, 200, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store',
        ]);
    }

    // ------------------------------------------------------------ Admin-Seite

    /**
     * @param array<string, string>|null $input Formularwerte nach einem Fehler
     */
    public function show(
        Request $request,
        User $user,
        ?string $error = null,
        ?array $input = null,
        int $status = 200,
    ): Response {
        $all = $this->settings->all();
        $config = MeshSettings::fromSettings($all);
        $values = $input ?? [
            'enabled' => ($all['mesh_enabled'] ?? '0') === '1' ? '1' : '',
            'node_id' => (string) ($all['mesh_node_id'] ?? ''),
            'name' => (string) ($all['mesh_node_name'] ?? ''),
            'address' => (string) ($all['mesh_address'] ?? ''),
            'api_url' => (string) ($all['mesh_api_url'] ?? ''),
            'ranges' => (string) ($all['mesh_ranges'] ?? ''),
            'key' => (string) ($all['mesh_key'] ?? ''),
            'backup_node' => (string) ($all['mesh_backup_node'] ?? ''),
            'interval' => (string) $config->interval,
            'down_after' => (string) $config->downAfter,
            'transport' => $config->transport,
            'unreachable_prompt_id' => (string) ($all['mesh_unreachable_prompt_id'] ?? ''),
        ];
        foreach (MeshSettings::DATASETS as $dataset) {
            $values['sync_' . $dataset] ??= $config->syncs($dataset) ? '1' : '';
        }
        if ($values['address'] === '') {
            $values['address'] = (string) ($request->server('SERVER_ADDR') ?? '');
        }
        $nodes = $this->pdo->query('SELECT * FROM mesh_nodes ORDER BY node_id')->fetchAll();
        $prompts = $this->pdo->query("SELECT id, name FROM prompts WHERE kind <> 'moh' ORDER BY name")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $guests = $this->pdo->query('SELECT origin, COUNT(*) FROM mesh_guests GROUP BY origin ORDER BY origin')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $local = json_decode($this->settings->get('mesh_local_guests', '[]'), true);
        $links = $this->pdo->query('SELECT id, name, host, mesh_cost FROM site_links WHERE mesh = 1 ORDER BY name')
            ->fetchAll();

        return new Response($this->view->render('mesh/index', [
            'title' => t('Knotenverbund'),
            'values' => $values,
            'config' => $config,
            'nodes' => $nodes,
            'links' => $links,
            'prompts' => $prompts,
            'guests' => $guests,
            'localGuests' => is_array($local) ? $local : [],
            'conflicts' => $this->overlaps($config, $nodes),
            'canEdit' => $user->role === Role::SystemAdmin,
            'running' => $this->serviceRunning($config),
            'error' => $error,
            'notice' => match ($request->query('saved')) {
                '1' => t('Gespeichert.'),
                'forgotten' => t('Knoten entfernt. Meldet er sich wieder, wird er neu aufgenommen.'),
                default => null,
            },
        ], 'layout'), $status);
    }

    public function save(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return new Response(t('Nur Systemadministratoren dürfen das ändern.'), 403, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }
        $fields = [
            'enabled', 'node_id', 'name', 'address', 'api_url', 'ranges', 'key', 'backup_node', 'interval',
            'down_after', 'transport', 'unreachable_prompt_id',
        ];
        $input = [];
        foreach ($fields as $field) {
            $input[$field] = $request->input($field);
        }
        foreach (MeshSettings::DATASETS as $dataset) {
            $input['sync_' . $dataset] = $request->input('sync_' . $dataset);
        }
        if ($request->input('generate_key') === '1') {
            $input['key'] = MeshSettings::generateKey();

            return $this->show($request, $user, t(
                'Neuer Verbundschlüssel erzeugt, aber noch nicht gespeichert. Denselben Schlüssel auf allen '
                    . 'Knoten eintragen.',
            ), $input);
        }
        try {
            $values = MeshSettings::fromInput($input);
        } catch (InvalidArgumentException $e) {
            return $this->show($request, $user, $e->getMessage(), $input, 422);
        }
        $changes = [];
        foreach ($values as $name => $value) {
            $before = $this->settings->get($name);
            if ($before !== $value) {
                $changes[$name] = $name === 'mesh_key'
                    ? ['from' => '***', 'to' => '***']
                    : ['from' => $before, 'to' => $value];
                $this->settings->set($name, $value);
            }
        }
        if (isset($changes['mesh_node_id'])) {
            // Neue Kennung: bisherige Versionen gehören zur alten Kennung
            $this->pdo->exec('DELETE FROM mesh_records');
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.mesh',
            'settings',
            'mesh',
            $changes,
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

        return Response::redirect('/mesh?saved=1');
    }

    /** Knoten aus der Liste entfernen (z. B. endgültig abgebaut). */
    public function forget(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return new Response(t('Nur Systemadministratoren dürfen das ändern.'), 403, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }
        $node = $request->input('node_id');
        $this->pdo->prepare('DELETE FROM mesh_nodes WHERE node_id = ?')->execute([$node]);
        $this->pdo->prepare('DELETE FROM mesh_guests WHERE origin = ?')->execute([$node]);
        $this->audit->log($user->id, $user->username, 'mesh.forget', 'mesh_node', $node, [], $request->clientIp());
        try {
            $this->asterisk->apply();
        } catch (RuntimeException) {
            // Der Dienst versucht es beim nächsten Herzschlag erneut
        }

        return Response::redirect('/mesh?saved=forgotten');
    }

    /**
     * Nummernbereiche, die mehrere Knoten für sich beanspruchen.
     *
     * @param list<array<string, mixed>> $nodes
     * @return list<string>
     */
    private function overlaps(MeshSettings $config, array $nodes): array
    {
        $owners = [];
        foreach ($config->ranges as $range) {
            $owners[] = [$range, $config->nodeId];
        }
        foreach ($nodes as $node) {
            foreach (array_filter(explode(',', (string) $node['ranges'])) as $range) {
                $owners[] = [$range, (string) $node['node_id']];
            }
        }
        $out = [];
        foreach ($owners as $i => [$a, $nodeA]) {
            foreach (array_slice($owners, $i + 1) as [$b, $nodeB]) {
                if ($nodeA !== $nodeB && (str_starts_with($a, $b) || str_starts_with($b, $a))) {
                    $out[] = t('{a} ({nodeA}) überschneidet sich mit {b} ({nodeB})', [
                        'a' => $a,
                        'nodeA' => $nodeA,
                        'b' => $b,
                        'nodeB' => $nodeB,
                    ]);
                }
            }
        }

        return $out;
    }

    private function serviceRunning(MeshSettings $config): bool
    {
        $at = $this->settings->get('mesh_last_tick');

        return $at !== '' && strtotime($at . ' UTC') >= time() - max(90, 3 * $config->interval);
    }
}
