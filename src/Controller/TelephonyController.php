<?php

declare(strict_types=1);

namespace Tx9\Controller;

use Tx9\Network\NetworkSettings;
use Tx9\Admin\Csv;
use Tx9\Admin\Module;
use Tx9\Admin\Modules\ContactsModule;
use Tx9\Admin\Modules\ExtensionsModule;
use Tx9\Admin\Modules\PhonesModule;
use Tx9\Admin\Modules\PromptsModule;
use Tx9\Admin\Modules\SchedulesModule;
use Tx9\Audit\AuditLogger;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Provisioning\Provisioning;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\FeatureCodes;
use Tx9\View\View;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Seiten neben Liste und Formular: Zugangsdaten, CSV-Import und -Export
 * (F-ADM-02), Vorschau der Provisionierung, Ansagen anhören, Tag/Nacht.
 */
final class TelephonyController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ExtensionsModule $extensions,
        private readonly ContactsModule $contacts,
        private readonly PhonesModule $phones,
        private readonly PromptsModule $prompts,
        private readonly SchedulesModule $schedules,
        private readonly Provisioning $provisioning,
        private readonly ModuleController $modules,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    // ------------------------------------------------------- Zugangsdaten

    public function credentials(Request $request, User $user): Response
    {
        if (!$this->extensions->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $id = (int) $request->query('id');
        $row = $this->extensions->find($id);
        if ($row === null) {
            return Response::redirect('/extensions');
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'extension.credentials_viewed',
            'extension',
            (string) $id,
            [],
            $request->clientIp(),
        );
        $settings = new SettingsRepository($this->pdo);
        $host = $settings->get('fqdn') ?: ($settings->get('public_ip') ?: (string) preg_replace(
            '/:\d+$/',
            '',
            (string) $request->header('Host'),
        ));

        return new Response($this->view->render('extensions/credentials', [
            'title' => t('Zugangsdaten'),
            'extension' => $row,
            'host' => $host,
            'voicemailCode' => FeatureCodes::fromSettings($settings->all())->get(FeatureCodes::VOICEMAIL),
            'sipPorts' => NetworkSettings::sipPorts($settings->all()),
        ] + $this->modules->flash(), 'layout'));
    }

    public function regenerate(Request $request, User $user): Response
    {
        if (!$this->extensions->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $id = (int) $request->input('id');
        if ($this->extensions->find($id) === null) {
            return Response::redirect('/extensions');
        }
        $this->extensions->regenerateSecret($id);
        $this->audit->log(
            $user->id,
            $user->username,
            'extension.secret_regenerated',
            'extension',
            (string) $id,
            [],
            $request->clientIp(),
        );
        $this->modules->apply(
            $this->extensions,
            t('Neues Passwort erzeugt. Alle Geräte dieser Nebenstelle müssen es bekommen.'),
        );

        return Response::redirect('/extensions/credentials?id=' . $id);
    }

    // --------------------------------------------------------------- CSV

    public function exportExtensions(Request $request, User $user): Response
    {
        $rows = [];
        foreach ($this->extensions->rows() as $row) {
            $rows[] = [
                $row['number'], $row['display_name'], $row['email'], $row['outbound_permission'],
                $row['outbound_caller_id'], $row['voicemail_enabled'], $row['enabled'],
            ];
        }

        return Csv::download('nebenstellen.csv', [
            'number', 'display_name', 'email', 'outbound_permission', 'outbound_caller_id',
            'voicemail_enabled', 'enabled',
        ], $rows);
    }

    public function exportContacts(Request $request, User $user): Response
    {
        $columns = [
            'first_name',
            'last_name',
            'company',
            'department',
            'phone_business',
            'phone_mobile',
            'phone_other',
            'email',
            'notes',
        ];
        $rows = [];
        foreach ($this->contacts->rows() as $row) {
            $rows[] = array_map(static fn (string $c): string => (string) $row[$c], $columns);
        }

        return Csv::download('kontakte.csv', $columns, $rows);
    }

    public function importForm(Request $request, User $user): Response
    {
        $module = $this->importModule($request->path);
        if (!$module->canEdit($user)) {
            return ModuleController::forbidden();
        }

        return $this->renderImport($module);
    }

    public function import(Request $request, User $user): Response
    {
        $module = $this->importModule($request->path);
        if (!$module->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $file = $request->file('file');
        if ($file === null || $file['error'] !== UPLOAD_ERR_OK) {
            return $this->renderImport($module, t('Bitte eine CSV-Datei auswählen.'), status: 422);
        }
        try {
            $rows = Csv::parse((string) file_get_contents($file['tmp_name']));
        } catch (InvalidArgumentException $e) {
            return $this->renderImport($module, $e->getMessage(), status: 422);
        }

        $defaults = $module === $this->extensions
            ? [
                'outbound_permission' => 'mobile',
                'voicemail_enabled' => '1',
                'enabled' => '1',
                'max_contacts' => '3',
                'ring_timeout_seconds' => '20',
            ]
            : [];
        $created = 0;
        $errors = [];
        foreach ($rows as $i => $row) {
            $post = array_filter($row, static fn (string $v): bool => $v !== '') + $defaults;
            try {
                $id = $module->save(new Request('POST', $module->path() . '/save', [], $post), null);
                $created++;
                $this->audit->log(
                    $user->id,
                    $user->username,
                    $module->auditType() . '.import',
                    $module->auditType(),
                    (string) $id,
                    [],
                    $request->clientIp(),
                );
            } catch (InvalidArgumentException $e) {
                $errors[] = t('Zeile {line}: {reason}', ['line' => $i + 2, 'reason' => $e->getMessage()]);
            }
        }
        if ($created > 0) {
            $this->modules->apply($module, t('{count} Einträge importiert.', ['count' => $created]));
        }
        if ($errors === []) {
            return Response::redirect($module->path());
        }

        return $this->renderImport(
            $module,
            implode("\n", array_slice($errors, 0, 50)),
            $created > 0 ? t('{count} Einträge importiert.', ['count' => $created]) : null,
            422,
        );
    }

    private function importModule(string $path): Module
    {
        return str_starts_with($path, '/contacts') ? $this->contacts : $this->extensions;
    }

    private function renderImport(
        Module $module,
        ?string $error = null,
        ?string $notice = null,
        int $status = 200,
    ): Response {
        $columns = $module === $this->extensions
            ? 'number;display_name;email;outbound_permission;outbound_caller_id;voicemail_enabled'
            : 'first_name;last_name;company;department;phone_business;phone_mobile;phone_other;email;notes';

        return new Response($this->view->render('module/import', [
            'title' => t('CSV-Import'),
            'module' => $module,
            'columns' => $columns,
            'error' => $error,
            'notice' => $notice,
        ], 'layout'), $status);
    }

    // ------------------------------------------------------------ Telefone

    public function phoneConfig(Request $request, User $user): Response
    {
        if (!$this->phones->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $id = (int) $request->query('id');
        $phone = $this->phones->find($id);
        if ($phone !== null && $phone['vendor'] === PhonesModule::GENERIC) {
            return $this->genericPhone($request, $user, $phone);
        }
        $content = $this->provisioning->preview($id, (string) $request->header('Host'));
        if ($phone === null || $content === null) {
            return Response::redirect('/phones');
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'phone.config_viewed',
            'phone',
            (string) $id,
            [],
            $request->clientIp(),
        );

        return new Response($this->view->render('phones/config', [
            'title' => t('Konfiguration'),
            'phone' => $this->phones->find($id) ?? $phone,
            'content' => $content,
            'access' => $this->provisioning->phoneAccess($id, (string) $request->header('Host')),
            'enrollment' => $this->provisioning->access((string) $request->header('Host')),
        ] + $this->modules->flash(), 'layout'));
    }

    /**
     * Telefon anderer Marke: keine erzeugte Datei, sondern alles, was von Hand
     * ins Telefon gehört (Server, Port, Verbindung, Zugangsdaten, SRTP, Codecs).
     *
     * @param array<string, mixed> $phone
     */
    private function genericPhone(Request $request, User $user, array $phone): Response
    {
        $this->audit->log(
            $user->id,
            $user->username,
            'phone.config_viewed',
            'phone',
            (string) $phone['id'],
            [],
            $request->clientIp(),
        );
        $extension = null;
        $srtp = false;
        if ($phone['extension_id'] !== null) {
            $extension = $this->extensions->find((int) $phone['extension_id']);
            // SRTP-Pflicht wie in Asterisk: Zertifikat da und alle Telefone der Nebenstelle über TLS
            $stmt = $this->pdo->prepare("SELECT MIN(transport = 'tls') FROM phones WHERE extension_id = ?");
            $stmt->execute([(int) $phone['extension_id']]);
            $srtp = $this->phones->tlsAvailable() && (int) $stmt->fetchColumn() === 1;
        }
        [$sipPort, $tlsPort] = $this->provisioning->sipPorts();

        return new Response($this->view->render('phones/manual', [
            'title' => t('Einrichtung'),
            'phone' => $phone,
            'extension' => $extension,
            'host' => $this->provisioning->host((string) $request->header('Host')),
            'port' => $phone['transport'] === 'tls' ? $tlsPort : $sipPort,
            'srtp' => $srtp,
            'tlsAvailable' => $this->phones->tlsAvailable(),
            'codecs' => $this->provisioning->codecs()->desk(['codecs' => $extension['codecs'] ?? null]),
            'voicemailCode' => FeatureCodes::fromSettings((new SettingsRepository($this->pdo))->all())
                ->get(FeatureCodes::VOICEMAIL),
        ] + $this->modules->flash(), 'layout'));
    }

    public function provision(Request $request): Response
    {
        return $this->provisioning->serve($request);
    }

    // -------------------------------------------------------------- Ansagen

    public function playPrompt(Request $request, User $user): Response
    {
        $audio = $this->prompts->audio((int) $request->query('id'));
        if ($audio === null) {
            return new Response(t('Nicht gefunden'), 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return new Response($audio['audio'], 200, [
            'Content-Type' => 'audio/wav',
            'Content-Length' => (string) strlen($audio['audio']),
            'Cache-Control' => 'private, max-age=60',
        ]);
    }

    /**
     * Per Telefon (*77) aufgenommene Ansagen sofort übernehmen, statt auf den
     * minütlichen Cron-Lauf zu warten.
     */
    public function importPhonePrompts(Request $request, User $user): Response
    {
        if (!$this->prompts->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $result = $this->prompts->inbox()->import();
        foreach ($result['imported'] as $name) {
            $this->audit->log(
                $user->id,
                $user->username,
                'prompt.phone_import',
                'prompt',
                null,
                ['name' => $name],
                $request->clientIp(),
            );
        }
        if ($result['imported'] === []) {
            $this->modules->setFlash(null, $result['errors'] === []
                ? t('Keine neuen Aufnahmen.')
                : implode(' ', $result['errors']));

            return Response::redirect('/prompts');
        }
        $this->modules->apply($this->prompts, t('Übernommen: {list}', [
            'list' => implode(', ', $result['imported']),
        ]));

        return Response::redirect('/prompts');
    }

    /**
     * Systemweite Standard-Wartemusik: Halten-Taste am Telefon und überall,
     * wo „Standard“ als Wartemusik ausgewählt ist.
     */
    public function saveDefaultMoh(Request $request, User $user): Response
    {
        if (!$this->prompts->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $id = $request->input('default_moh');
        if (!array_key_exists($id, PromptsModule::choices($this->pdo, 'moh', ''))) {
            $id = '';
        }
        (new SettingsRepository($this->pdo))->set('default_moh_id', $id);
        $this->audit->log(
            $user->id,
            $user->username,
            'settings.default_moh',
            'settings',
            'default_moh',
            ['prompt_id' => $id],
            $request->clientIp(),
        );
        $this->modules->apply($this->prompts, t('Gespeichert.'));

        return Response::redirect('/prompts');
    }

    // ------------------------------------------------------ Tag/Nacht

    public function scheduleMode(Request $request, User $user): Response
    {
        if (!$this->schedules->canEdit($user)) {
            return ModuleController::forbidden();
        }
        $id = (int) $request->input('id');
        $mode = $request->input('mode');
        if ($this->schedules->find($id) === null || !in_array($mode, SchedulesModule::MODES, true)) {
            return Response::redirect('/schedules');
        }
        try {
            $this->schedules->setMode($id, $mode);
            $this->modules->setFlash(t('Umgeschaltet: {mode}', ['mode' => SchedulesModule::modeLabels()[$mode]]));
            $this->audit->log(
                $user->id,
                $user->username,
                'schedule.mode',
                'schedule',
                (string) $id,
                ['mode' => $mode],
                $request->clientIp(),
            );
        } catch (RuntimeException $e) {
            $this->modules->setFlash(null, $e->getMessage());
        }

        return Response::redirect('/schedules');
    }
}
