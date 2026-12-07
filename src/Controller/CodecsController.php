<?php

declare(strict_types=1);

namespace Tx9\Controller;

use Tx9\Asterisk\AsteriskConfigurator;
use Tx9\Audit\AuditLogger;
use Tx9\Auth\Role;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Pbx\PbxEngine;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\Codecs;
use Tx9\View\View;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Einstellungen > Codecs: Standardliste und eigene Listen je Gerätetyp, dazu
 * welche Codecs Asterisk umkodieren kann und wo voraussichtlich umkodiert wird.
 */
final class CodecsController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $settings,
        private readonly AsteriskConfigurator $asterisk,
        private readonly PbxEngine $engine,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    /**
     * @param array<string, string>|null $input Kommalisten nach einem Fehler
     */
    public function show(
        Request $request,
        User $user,
        ?string $error = null,
        ?array $input = null,
        int $status = 200,
    ): Response {
        $codecs = Codecs::fromSettings($this->settings->all());
        $modules = $this->engine->modulesLoaded(Codecs::modules());

        return new Response($this->view->render('settings/codecs', [
            'title' => t('Codecs'),
            'lists' => $input ?? $codecs->raw(),
            'codecs' => $codecs,
            'modules' => $modules,
            'matrix' => $this->matrix($codecs, $modules),
            'overrides' => $this->overrides(),
            'g729Command' => 'bash ' . dirname(__DIR__, 2) . '/bin/tx9-install-g729',
            'canEdit' => $user->role === Role::SystemAdmin,
            'error' => $error,
            'notice' => $request->query('saved') === '1'
                ? t('Gespeichert. Telefone und Smartphones übernehmen die Codecs bei der nächsten Provisionierung.')
                : null,
        ], 'layout'), $status);
    }

    public function save(Request $request, User $user): Response
    {
        if ($user->role !== Role::SystemAdmin) {
            return new Response(t('Nur Systemadministratoren dürfen das ändern.'), 403, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }

        $input = [
            'default' => Codecs::fromChecklist(
                $request->inputArray('default_on'),
                $request->inputArray('default_pos'),
            ),
        ];
        foreach (Codecs::TYPES as $type) {
            $input[$type] = $request->input($type . '_mode') === 'own'
                ? Codecs::fromChecklist($request->inputArray($type . '_on'), $request->inputArray($type . '_pos'))
                : '';
        }
        try {
            $codecs = Codecs::fromInput($input);
            foreach (Codecs::TYPES as $type) {
                if ($request->input($type . '_mode') === 'own' && $input[$type] === '') {
                    throw new InvalidArgumentException(t(
                        'Bitte für „{type}“ mindestens einen Codec auswählen oder „wie Standard“ wählen.',
                        ['type' => self::typeLabels()[$type]],
                    ));
                }
            }
        } catch (InvalidArgumentException $e) {
            return $this->show($request, $user, $e->getMessage(), $input, 422);
        }

        $before = Codecs::fromSettings($this->settings->all())->raw();
        $changes = [];
        foreach ($codecs->raw() as $key => $value) {
            if (($before[$key] ?? '') !== $value) {
                $changes[$key] = ['from' => $before[$key] ?? '', 'to' => $value];
            }
        }
        foreach ($codecs->toSettings() as $name => $value) {
            $this->settings->set($name, $value);
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.codecs',
            'settings',
            'codecs',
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

        return Response::redirect('/settings/codecs?saved=1');
    }

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            'default' => t('Standard'),
            Codecs::DESK => t('Tischtelefone'),
            Codecs::MOBILE => t('Smartphone-App'),
            Codecs::WEBRTC => t('Webclient (WebRTC)'),
        ];
    }

    /**
     * Wer mit wem: Gerätetypen untereinander und mit jedem aktiven Trunk.
     *
     * @param array<string, bool>|null $modules
     * @return array{columns: array<string, string>, rows: array<string, array<string, array{kind: string,
     *     from: string, to: string, missing: list<string>}>>}
     */
    private function matrix(Codecs $codecs, ?array $modules): array
    {
        $lists = [];
        $columns = [];
        foreach (Codecs::TYPES as $type) {
            $lists[$type] = $codecs->forType($type);
            $columns[$type] = self::typeLabels()[$type];
        }
        $trunkLists = [];
        $trunks = $this->pdo->query('SELECT id, name, codecs FROM trunks WHERE enabled = 1 ORDER BY priority, id');
        foreach ($trunks->fetchAll() as $trunk) {
            $key = 'trunk-' . (int) $trunk['id'];
            $columns[$key] = t('Trunk {name}', ['name' => (string) $trunk['name']]);
            $trunkLists[$key] = array_values(array_filter(
                explode(',', strtolower((string) $trunk['codecs'])),
                static fn (string $c): bool => $c !== '',
            ));
        }
        $rows = [];
        foreach (Codecs::TYPES as $type) {
            foreach ($lists + $trunkLists as $key => $other) {
                $rows[$type][$key] = Codecs::path($lists[$type], $other, $modules);
            }
        }

        return ['columns' => $columns, 'rows' => $rows];
    }

    /**
     * Nebenstellen mit eigener Codec-Liste.
     *
     * @return list<array{number: string, name: string, codecs: string, mobile_codecs: string}>
     */
    private function overrides(): array
    {
        $rows = $this->pdo->query(
            'SELECT number, display_name, codecs, mobile_codecs FROM extensions'
                . ' WHERE codecs IS NOT NULL OR mobile_codecs IS NOT NULL ORDER BY number',
        )->fetchAll();

        return array_map(static fn (array $r): array => [
            'number' => (string) $r['number'],
            'name' => (string) $r['display_name'],
            'codecs' => (string) ($r['codecs'] ?? ''),
            'mobile_codecs' => (string) ($r['mobile_codecs'] ?? ''),
        ], $rows);
    }
}
