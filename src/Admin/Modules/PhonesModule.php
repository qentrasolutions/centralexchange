<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Asterisk\ConfigGenerator;
use Cenx\Auth\User;
use Cenx\Controller\PhoneProvisioningController;
use Cenx\Http\Request;
use Cenx\Pbx\PbxEngine;
use Cenx\Provisioning\Provisioning;
use Cenx\Provisioning\Redirect\Redirector;
use Cenx\Telephony\MobileDevices;
use InvalidArgumentException;
use PDO;

/**
 * Telefone (F-END-01 bis F-END-03): Tischtelefone per MAC-Adresse einer
 * Nebenstelle zuordnen und automatisch provisionieren; Übersicht aller
 * angemeldeten Geräte mit Adresse und Firmware, unbekannte Telefone, die eine
 * Konfiguration abrufen wollten, und Eintrag beim Hersteller-Dienst.
 */
final class PhonesModule extends Module
{
    /** @var list<array<string, string>>|null */
    private ?array $contacts = null;

    public function __construct(
        PDO $pdo,
        private readonly ?PbxEngine $engine = null,
        private readonly ?Provisioning $provisioning = null,
        private readonly ?Redirector $redirector = null,
    ) {
        parent::__construct($pdo);
    }

    public function path(): string
    {
        return '/phones';
    }

    public function title(): string
    {
        return t('Telefone');
    }

    public function singular(): string
    {
        return t('Telefon');
    }

    public function table(): string
    {
        return 'phones';
    }

    public function auditType(): string
    {
        return 'phone';
    }

    public function affectsAsterisk(): bool
    {
        return false;
    }

    public function description(): string
    {
        return t(
            'Tischtelefone von Yealink, Snom und Grandstream holen ihre Einstellungen beim Start per HTTPS von dieser '
                . 'Anlage, jedes mit eigenem Zugang. Neue Telefone kommen über den Dienst des Herstellers oder den '
                . 'Erstzugang (DHCP-Option 66) zu ihrer Konfiguration.',
        );
    }

    protected function searchColumns(): array
    {
        return ['mac', 'label', 'model', 'serial_number'];
    }

    protected function orderBy(): string
    {
        return 'label, mac';
    }

    /**
     * @return array<string, string>
     */
    public static function vendors(): array
    {
        return ['yealink' => 'Yealink', 'snom' => 'Snom', 'grandstream' => 'Grandstream'];
    }

    public function fields(): array
    {
        $extensions = ['' => t('– keine –')];
        foreach (
            $this->pdo->query(
                'SELECT id, number, display_name FROM extensions ORDER BY number',
            )->fetchAll() as $e
        ) {
            $extensions[(string) $e['id']] = $e['number'] . ' ' . $e['display_name'];
        }

        return [
            new Field('mac', t('MAC-Adresse'), required: true, max: 17, placeholder: '80:5E:C0:12:34:56'),
            new Field('vendor', t('Hersteller'), 'select', options: self::vendors(), default: 'yealink'),
            new Field('model', t('Modell'), max: 64, placeholder: 'T54W'),
            new Field('label', t('Bezeichnung'), max: 64, placeholder: t('z. B. Empfang')),
            new Field('extension_id', t('Nebenstelle'), 'select', options: $extensions, nullable: true),
            new Field('transport', t('Verbindung'), 'select', options: [
                'udp' => 'UDP',
                'tcp' => 'TCP',
                'tls' => t('TLS (verschlüsselt)'),
            ], default: 'udp', hint: t(
                'Mit TLS sind auch die Gespräche verschlüsselt (SRTP, Pflicht). Danach das Telefon neu laden.'
            )),
            new Field(
                'blf_keys',
                t('Funktionstasten'),
                max: 512,
                placeholder: '101, 102, 600',
                hint: t('Nummern für Besetztlampenfeld und Kurzwahl, durch Komma getrennt')
            ),
            new Field(
                'serial_number',
                t('Seriennummer'),
                max: 64,
                hint: t('Nur für Grandstream GDMS nötig, steht auf dem Etikett des Telefons')
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'label' => t('Bezeichnung'),
            'mac' => t('MAC-Adresse'),
            'device' => t('Gerät'),
            'extension' => t('Nebenstelle'),
            'state' => t('Status'),
            'access' => t('Provisionierung'),
            'last_provisioned_at' => t('Zuletzt provisioniert'),
        ];
    }

    protected function decorate(array $row): array
    {
        $row['extension'] = '';
        $row['endpoint'] = '';
        if ($row['extension_id'] !== null) {
            $stmt = $this->pdo->prepare('SELECT number, display_name, sip_username FROM extensions WHERE id = ?');
            $stmt->execute([(int) $row['extension_id']]);
            $ext = $stmt->fetch();
            if ($ext !== false) {
                $row['extension'] = $ext['number'] . ' ' . $ext['display_name'];
                $row['endpoint'] = (string) $ext['sip_username'];
            }
        }

        return $row;
    }

    public function cell(string $column, array $row): string
    {
        return match ($column) {
            'label' => $row['label'] !== '' ? (string) $row['label'] : self::formatMac((string) $row['mac']),
            'mac' => self::formatMac((string) $row['mac']),
            'device' => trim((self::vendors()[$row['vendor']] ?? '') . ' ' . $row['model']),
            'state' => $this->state($row),
            'access' => $row['enrolled_at'] !== null ? t('eigener Zugang') : t('wartet auf ersten Abruf'),
            'last_provisioned_at' => (string) ($row['last_provisioned_at'] ?? '') === ''
                ? t('noch nie')
                : $row['last_provisioned_at'] . ' UTC',
            default => parent::cell($column, $row),
        };
    }

    /**
     * @param array<string, mixed> $row
     */
    private function state(array $row): string
    {
        if (($row['blocked_at'] ?? null) !== null) {
            return t('gesperrt');
        }
        if ($row['endpoint'] === '') {
            return '–';
        }
        foreach ($this->contacts() as $contact) {
            if ($contact['endpoint'] === $row['endpoint'] && $contact['status'] !== 'Unavailable') {
                return t('angemeldet');
            }
        }

        return t('nicht angemeldet');
    }

    /**
     * @return list<array<string, string>>
     */
    public function contacts(): array
    {
        return $this->contacts ??= $this->engine?->contacts() ?? [];
    }

    public function bulkActions(User $user): array
    {
        if (!$this->canEdit($user)) {
            return [];
        }

        return [
            'resync' => t('Konfiguration neu laden'),
            'reboot' => t('Neu starten'),
            'block' => t('Sperren'),
            'unblock' => t('Entsperren'),
            'new_secret' => t('Neuen Provisionierungs-Zugang erzeugen'),
            'delete' => t('Löschen'),
        ];
    }

    public function bulkConfirm(string $action): string
    {
        return match ($action) {
            'delete' => t('Die markierten Telefone endgültig löschen?'),
            'reboot' => t('Die markierten Telefone jetzt neu starten? Laufende Gespräche brechen ab.'),
            'block' => t('Die markierten Telefone sperren? Sie bekommen dann keine Konfiguration mehr.'),
            'new_secret' => t('Neuen Zugang erzeugen? Die Telefone müssen sich danach über den Erstzugang neu melden.'),
            default => '',
        };
    }

    public function bulkCategories(array $row): array
    {
        $categories = [
            t('Status') => $row['endpoint'] === '' && ($row['blocked_at'] ?? null) === null
                ? t('ohne Nebenstelle')
                : $this->state($row),
            t('Hersteller') => self::vendors()[$row['vendor']] ?? (string) $row['vendor'],
        ];
        if ((string) $row['model'] !== '') {
            $categories[t('Modell')] = trim((self::vendors()[$row['vendor']] ?? '') . ' ' . $row['model']);
        }
        $categories[t('Nebenstelle')] = $row['extension'] !== '' ? (string) $row['extension'] : t('ohne');
        $categories[t('Verbindung')] = strtoupper((string) $row['transport']);
        $categories[t('Provisionierung')] = $row['enrolled_at'] !== null
            ? t('eigener Zugang')
            : t('wartet auf ersten Abruf');

        return $categories;
    }

    public function bulk(string $action, array $ids): array
    {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $count = count($ids);

        switch ($action) {
            case 'block':
            case 'unblock':
                $this->pdo->prepare(
                    'UPDATE phones SET blocked_at = ' . ($action === 'block' ? 'UTC_TIMESTAMP()' : 'NULL')
                        . " WHERE id IN ({$in})",
                )->execute($ids);

                return [$action === 'block'
                    ? t('{count} Telefon(e) gesperrt.', ['count' => $count])
                    : t('{count} Telefon(e) entsperrt.', ['count' => $count]), false];
            case 'new_secret':
                foreach ($ids as $id) {
                    $this->provisioning?->regenerateSecret($id);
                    $vendor = (string) ($this->find($id)['vendor'] ?? '');
                    if ($this->redirector?->configured($vendor) === true) {
                        $this->redirector->register($id);
                    }
                }

                return [t(
                    'Neuer Zugang für {count} Telefon(e). Sie melden sich einmal über den Erstzugang '
                        . 'oder den Hersteller-Dienst neu.',
                    ['count' => $count],
                ), false];
            case 'delete':
                foreach ($ids as $id) {
                    $this->delete($id);
                }

                return [t('{count} Telefon(e) gelöscht.', ['count' => $count]), true];
            case 'resync':
            case 'reboot':
                return [$this->notify($ids, $action === 'reboot'), false];
        }

        throw new InvalidArgumentException(t('Unbekannte Aktion.'));
    }

    /**
     * Neu laden oder neu starten per SIP NOTIFY, je Nebenstelle einmal.
     *
     * @param list<int> $ids
     */
    private function notify(array $ids, bool $reboot): string
    {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT e.sip_username FROM phones p JOIN extensions e ON e.id = p.extension_id'
                . " WHERE p.id IN ({$in}) AND p.blocked_at IS NULL",
        );
        $stmt->execute($ids);
        $sent = 0;
        $failed = '';
        foreach ($stmt->fetchAll() as $row) {
            try {
                if ($this->engine === null) {
                    throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
                }
                $this->engine->notifyEndpoint(
                    ConfigGenerator::endpointName($row),
                    $reboot ? PhoneProvisioningController::EVENT_REBOOT : PhoneProvisioningController::EVENT_RESYNC,
                );
                $sent++;
            } catch (\Throwable $e) {
                $failed = $e->getMessage();
            }
        }
        if ($sent === 0) {
            throw new InvalidArgumentException($failed !== ''
                ? t('Telefon nicht erreicht: {error}', ['error' => $failed])
                : t('Kein Telefon mit Nebenstelle: Ohne Anmeldung erreicht CENX das Telefon nicht.'));
        }

        return $reboot
            ? t('Neustart an {count} Telefon(e) geschickt.', ['count' => $sent])
            : t('Aufforderung zum Neuladen an {count} Telefon(e) geschickt. '
                . 'Angemeldete Telefone holen ihre Konfiguration jetzt neu.', ['count' => $sent]);
    }

    public function headerLinks(User $user): array
    {
        return $this->canEdit($user) ? [t('Provisionierung') => '/phones/provisioning'] : [];
    }

    public function rowLinks(array $row, User $user): array
    {
        return $this->canEdit($user) ? [t('Konfiguration') => '/phones/config?id=' . (int) $row['id']] : [];
    }

    public function indexExtra(User $user): ?array
    {
        $extensions = [];
        foreach ($this->pdo->query('SELECT number, display_name, sip_username FROM extensions')->fetchAll() as $e) {
            $extensions[ConfigGenerator::endpointName($e)] = $e['number'] . ' ' . $e['display_name'];
        }
        $canEdit = $this->canEdit($user);

        return ['phones/extra', [
            'provisioning' => $canEdit ? $this->provisioning?->access() : null,
            'discoveries' => $canEdit ? $this->provisioning?->discoveries() ?? [] : [],
            'contacts' => $this->contacts(),
            'extensionNames' => $extensions,
            'connected' => $this->engine !== null && $this->engine->status()->connected,
            'mobileDevices' => $canEdit ? $this->mobileDevices() : [],
        ]];
    }

    /**
     * Smartphones mit Zustand (angemeldet, nicht angemeldet, gesperrt), so sortiert:
     * angemeldete zuerst, gesperrte zuletzt, innerhalb davon nach Nebenstelle und neuestem zuerst.
     *
     * @return list<array<string, mixed>>
     */
    private function mobileDevices(): array
    {
        $registered = [];
        foreach ($this->contacts() as $contact) {
            $registered[(string) ($contact['endpoint'] ?? '')] = true;
        }
        $rank = ['registered' => 0, 'unregistered' => 1, 'revoked' => 2];
        $devices = [];
        foreach ((new MobileDevices($this->pdo))->all() as $device) {
            $device['state'] = match (true) {
                $device['status'] === 'revoked' => 'revoked',
                isset($registered[$device['endpoint']]) => 'registered',
                default => 'unregistered',
            };
            $device['state_rank'] = $rank[$device['state']];
            $devices[] = $device;
        }
        usort($devices, static fn (array $a, array $b): int => [
            $a['state_rank'],
            $a['extension_number'],
            $b['enrolled_at'],
        ] <=> [
            $b['state_rank'],
            $b['extension_number'],
            $a['enrolled_at'],
        ]);

        return $devices;
    }

    public function prefill(Request $request): array
    {
        $mac = strtolower((string) preg_replace('/[^0-9A-Fa-f]/', '', $request->query('mac')));
        if (strlen($mac) !== 12) {
            return [];
        }
        $values = ['mac' => self::formatMac($mac)];
        if (array_key_exists($request->query('vendor'), self::vendors())) {
            $values['vendor'] = $request->query('vendor');
        }
        $model = $request->query('model');
        if (preg_match('/^[A-Za-z0-9 ._-]{1,64}$/', $model)) {
            $values['model'] = $model;
        }

        return $values;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $mac = strtolower((string) preg_replace('/[^0-9A-Fa-f]/', '', (string) $values['mac']));
        if (strlen($mac) !== 12) {
            throw new InvalidArgumentException(t('Die MAC-Adresse hat 12 Hexadezimalstellen.'));
        }
        $values['mac'] = $mac;
        if ($values['extension_id'] !== null) {
            $values['extension_id'] = (int) $values['extension_id'];
        }
        $keys = [];
        foreach (preg_split('/[\s,;]+/', (string) $values['blf_keys']) ?: [] as $key) {
            if ($key === '') {
                continue;
            }
            if (!preg_match('/^[0-9*#]{1,20}$/', $key)) {
                throw new InvalidArgumentException(t('Ungültige Funktionstaste: {key}', ['key' => $key]));
            }
            $keys[] = $key;
        }
        if (count($keys) > 40) {
            throw new InvalidArgumentException(t('Höchstens 40 Funktionstasten.'));
        }
        $values['blf_keys'] = implode(',', $keys);
        $values['serial_number'] = trim((string) $values['serial_number']);
        if ($values['serial_number'] !== '' && !preg_match('/^[A-Za-z0-9-]{1,64}$/', $values['serial_number'])) {
            throw new InvalidArgumentException(t('Die Seriennummer besteht aus Buchstaben und Ziffern.'));
        }

        return $values;
    }

    public function save(Request $request, ?int $id): int
    {
        $existing = $id === null ? null : $this->find($id);
        $savedId = parent::save($request, $id);
        // Nach dem Speichern (außerhalb der Transaktion): beim Hersteller-Dienst eintragen
        $phone = $this->find($savedId);
        if ($phone === null || !($this->redirector?->configured((string) $phone['vendor']) ?? false)) {
            return $savedId;
        }
        $changed = $existing === null
            || $existing['mac'] !== $phone['mac']
            || $existing['vendor'] !== $phone['vendor']
            || $existing['serial_number'] !== $phone['serial_number']
            || $existing['redirect_status'] !== 'ok';
        if ($changed) {
            $this->redirector?->register($savedId);
        }

        return $savedId;
    }

    protected function afterSave(int $id, Request $request, ?array $existing): void
    {
        $stmt = $this->pdo->prepare('SELECT mac FROM phones WHERE id = ?');
        $stmt->execute([$id]);
        $mac = (string) $stmt->fetchColumn();
        $this->provisioning?->dismissDiscovery($mac);
        if ($existing !== null && $existing['mac'] !== $mac) {
            // Neue MAC-Adresse: anderes Gerät, also auch ein neuer Zugang
            $this->provisioning?->regenerateSecret($id);
        }
    }

    public function auditValues(array $row): array
    {
        // Das Provisionierungs-Passwort gehört nicht ins Protokoll
        unset($row['prov_secret']);

        return parent::auditValues($row);
    }

    public static function formatMac(string $mac): string
    {
        return strtoupper(implode(':', str_split($mac, 2)));
    }
}
