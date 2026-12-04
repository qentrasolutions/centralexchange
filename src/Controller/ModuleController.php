<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Admin\Module;
use Cenx\Asterisk\AsteriskConfigurator;
use Cenx\Audit\AuditLogger;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Http\Router;
use Cenx\Http\Session;
use Cenx\View\View;
use InvalidArgumentException;
use RuntimeException;

/**
 * Liste, Formular, Speichern und Löschen für alle Verwaltungsbereiche, die
 * ein Module beschreibt. Nach jeder Änderung wird die Asterisk-Konfiguration
 * neu erzeugt (RB-04); schlägt das fehl, bleibt die Änderung gespeichert und
 * die Seite zeigt den Grund.
 */
final class ModuleController
{
    private const FLASH = 'module_flash';

    public function __construct(
        private readonly AsteriskConfigurator $asterisk,
        private readonly AuditLogger $audit,
        private readonly Session $session,
        private readonly View $view,
    ) {
    }

    /**
     * @param callable(callable(Request, User): Response): callable(Request): Response $guard
     */
    public function register(Router $router, Module $module, callable $guard): void
    {
        $path = $module->path();
        $router->get($path, $guard(fn (Request $r, User $u): Response => $this->index($module, $r, $u)));
        $router->get($path . '/edit', $guard(fn (Request $r, User $u): Response => $this->edit($module, $r, $u)));
        $router->post($path . '/save', $guard(fn (Request $r, User $u): Response => $this->save($module, $r, $u)));
        $router->post($path . '/delete', $guard(fn (Request $r, User $u): Response => $this->delete($module, $r, $u)));
        $router->post($path . '/bulk', $guard(fn (Request $r, User $u): Response => $this->bulk($module, $r, $u)));
    }

    public function index(Module $module, Request $request, User $user): Response
    {
        $search = $request->query('q');

        return new Response($this->view->render('module/index', [
            'title' => $module->title(),
            'module' => $module,
            'rows' => $module->rows($search),
            'search' => $search,
            'canEdit' => $module->canEdit($user),
            'canCreate' => $module->canCreate($user),
            'user' => $user,
        ] + $this->flash(), 'layout'));
    }

    public function edit(Module $module, Request $request, User $user): Response
    {
        $id = $request->query('id');
        $row = null;
        if ($id !== '') {
            $row = ctype_digit($id) ? $module->find((int) $id) : null;
            if ($row === null) {
                return new Response(t('Nicht gefunden'), 404, ['Content-Type' => 'text/plain; charset=utf-8']);
            }
        }

        $values = $module->formValues($row);
        if ($row === null) {
            $values = array_replace($values, $module->prefill($request));
        }

        return $this->form($module, $user, $row, $values);
    }

    public function save(Module $module, Request $request, User $user): Response
    {
        if (!$module->canEdit($user)) {
            return self::forbidden();
        }
        $id = $request->input('id');
        $id = ctype_digit($id) ? (int) $id : null;
        if ($id === null && !$module->canCreate($user)) {
            return self::forbidden();
        }
        $before = $id === null ? null : $module->find($id);
        $module->actingAs($user);

        try {
            $savedId = $module->save($request, $id);
        } catch (InvalidArgumentException $e) {
            return $this->form($module, $user, $before, $module->inputValues($request), $e->getMessage(), 422);
        }

        $after = $module->find($savedId) ?? [];
        $this->audit->log(
            $user->id,
            $user->username,
            $module->auditType() . ($id === null ? '.create' : '.update'),
            $module->auditType(),
            (string) $savedId,
            self::changes($module->auditValues($before ?? []), $module->auditValues($after)),
            $request->clientIp(),
        );
        $this->apply($module, $id === null ? t('Angelegt.') : t('Gespeichert.'));

        $next = $request->input('_next');

        return Response::redirect(self::safeNext($next) ?? $module->path());
    }

    public function delete(Module $module, Request $request, User $user): Response
    {
        if (!$module->canEdit($user)) {
            return self::forbidden();
        }
        $id = $request->input('id');
        $row = ctype_digit($id) ? $module->find((int) $id) : null;
        if ($row === null) {
            return Response::redirect($module->path());
        }
        $module->actingAs($user);
        try {
            $module->delete((int) $id);
        } catch (InvalidArgumentException $e) {
            $this->session->set(self::FLASH, ['error' => $e->getMessage()]);

            return Response::redirect($module->path());
        }
        $this->audit->log(
            $user->id,
            $user->username,
            $module->auditType() . '.delete',
            $module->auditType(),
            (string) $id,
            $module->auditValues($row),
            $request->clientIp(),
        );
        $this->apply($module, t('Gelöscht.'));

        return Response::redirect($module->path());
    }

    /**
     * Sammelaktion für die markierten Zeilen (z. B. sperren, neu laden, löschen).
     */
    public function bulk(Module $module, Request $request, User $user): Response
    {
        if (!$module->canEdit($user)) {
            return self::forbidden();
        }
        $action = $request->input('action');
        if (!array_key_exists($action, $module->bulkActions($user))) {
            $this->setFlash(null, t('Bitte eine Aktion wählen.'));

            return Response::redirect($module->path());
        }
        $ids = [];
        foreach ($request->inputArray('ids') as $id) {
            if (is_string($id) && ctype_digit($id) && $module->find((int) $id) !== null) {
                $ids[(int) $id] = (int) $id;
            }
        }
        if ($ids === []) {
            $this->setFlash(null, t('Keine Einträge markiert.'));

            return Response::redirect($module->path());
        }
        $module->actingAs($user);
        try {
            [$notice, $changed] = $module->bulk($action, array_values($ids));
        } catch (InvalidArgumentException $e) {
            $this->setFlash(null, $e->getMessage());

            return Response::redirect($module->path());
        }
        $this->audit->log(
            $user->id,
            $user->username,
            $module->auditType() . '.bulk_' . $action,
            $module->auditType(),
            null,
            ['ids' => array_values($ids)],
            $request->clientIp(),
        );
        if ($changed) {
            $this->apply($module, $notice);
        } else {
            $this->setFlash($notice);
        }

        return Response::redirect($module->path());
    }

    /**
     * Konfiguration neu erzeugen und das Ergebnis für die nächste Seite merken.
     */
    public function apply(Module $module, string $notice): void
    {
        $flash = ['notice' => $notice];
        if ($module->affectsAsterisk()) {
            try {
                $this->asterisk->apply();
            } catch (RuntimeException | InvalidArgumentException $e) {
                $flash['error'] = t('Gespeichert, aber Asterisk konnte nicht übernommen werden: {reason}', [
                    'reason' => $e->getMessage(),
                ]);
            }
        }
        $this->session->set(self::FLASH, $flash);
    }

    /**
     * @return array{notice: string|null, error: string|null}
     */
    public function flash(): array
    {
        $flash = $this->session->get(self::FLASH);
        $this->session->remove(self::FLASH);
        $flash = is_array($flash) ? $flash : [];

        return [
            'notice' => isset($flash['notice']) ? (string) $flash['notice'] : null,
            'error' => isset($flash['error']) ? (string) $flash['error'] : null,
        ];
    }

    public function setFlash(?string $notice, ?string $error = null): void
    {
        $this->session->set(self::FLASH, array_filter(['notice' => $notice, 'error' => $error]));
    }

    /**
     * @param array<string, mixed>|null $row
     * @param array<string, mixed> $values
     */
    private function form(
        Module $module,
        User $user,
        ?array $row,
        array $values,
        ?string $error = null,
        int $status = 200,
    ): Response {
        return new Response($this->view->render('module/form', [
            'title' => $row === null
                ? t('{item} anlegen', ['item' => $module->singular()])
                : t('{item} bearbeiten', ['item' => $module->singular()]),
            'module' => $module,
            'row' => $row,
            'values' => $values,
            'error' => $error,
            'canEdit' => $module->canEdit($user),
            'user' => $user,
        ] + $module->viewData(), 'layout'), $status);
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private static function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $key => $value) {
            if (is_string($value) && strlen($value) > 512) {
                continue;
            }
            if ((string) ($before[$key] ?? '') !== (string) $value) {
                $changes[$key] = ['from' => $before[$key] ?? null, 'to' => $value];
            }
        }

        return $changes;
    }

    private static function safeNext(string $next): ?string
    {
        return preg_match('#^/[a-z0-9/_-]*(\?[a-z0-9=&_-]*)?$#i', $next) ? $next : null;
    }

    public static function forbidden(): Response
    {
        return new Response(t('Dafür fehlt die Berechtigung.'), 403, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
