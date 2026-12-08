<?php

declare(strict_types=1);

namespace Tx9\Controller;

use Tx9\Admin\Modules\EmergencyNumbersModule;
use Tx9\Audit\AuditLogger;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Http\Response;
use InvalidArgumentException;

/**
 * Notrufnummern aus einer Vorlage (Land) ergänzen.
 */
final class EmergencyNumbersController
{
    public function __construct(
        private readonly EmergencyNumbersModule $module,
        private readonly ModuleController $modules,
        private readonly AuditLogger $audit,
    ) {
    }

    public function addTemplate(Request $request, User $user): Response
    {
        if (!$this->module->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $numbers = array_values(array_filter($request->inputArray('numbers'), 'is_string'));
        try {
            $result = $this->module->addFromTemplate($request->input('country'), $numbers);
        } catch (InvalidArgumentException $e) {
            $this->modules->setFlash(null, $e->getMessage());

            return Response::redirect($this->module->path());
        }
        if ($result['added'] === []) {
            $this->modules->setFlash(null, $result['skipped'] === []
                ? t('Nichts ausgewählt oder schon angelegt.')
                : implode(' ', $result['skipped']));

            return Response::redirect($this->module->path());
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'emergency_number.template',
            'emergency_number',
            null,
            ['country' => $request->input('country'), 'added' => $result['added']],
            $request->clientIp(),
        );
        $notice = t('Angelegt: {list}', ['list' => implode(', ', $result['added'])]);
        if ($result['skipped'] !== []) {
            $notice .= ' ' . t('Nicht angelegt: {list}', ['list' => implode(' ', $result['skipped'])]);
        }
        $this->modules->apply($this->module, $notice);

        return Response::redirect($this->module->path());
    }
}
