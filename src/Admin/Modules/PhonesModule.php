<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Asterisk\ConfigGenerator;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Pbx\PbxEngine;
use Cenx\Provisioning\Provisioning;
use InvalidArgumentException;
use PDO;

/**
 * Telefone (F-END-01 bis F-END-03): Tischtelefone per MAC-Adresse einer
 * Nebenstelle zuordnen und automatisch provisionieren; Übersicht aller
 * angemeldeten Geräte mit Adresse und Firmware.
 */
final class PhonesModule extends Module
{
    /** @var list<array<string, string>>|null */
    private ?array $contacts = null;

    public function __construct(
        PDO $pdo,
        private readonly ?PbxEngine $engine = null,
        private readonly ?Provisioning $provisioning = null,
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
                . 'Anlage. Die Provisionierungs-Adresse unten im Telefon oder per DHCP-Option 66 eintragen.',
        );
    }

    protected function searchColumns(): array
    {
        return ['mac', 'label', 'model'];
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
            ], default: 'udp'),
            new Field(
                'blf_keys',
                t('Funktionstasten'),
                max: 512,
                placeholder: '101, 102, 600',
                hint: t('Nummern für Besetztlampenfeld und Kurzwahl, durch Komma getrennt')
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

        return ['phones/extra', [
            'provisioning' => $this->canEdit($user) ? $this->provisioning?->access() : null,
            'contacts' => $this->contacts(),
            'extensionNames' => $extensions,
            'connected' => $this->engine !== null && $this->engine->status()->connected,
        ]];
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

        return $values;
    }

    public static function formatMac(string $mac): string
    {
        return strtoupper(implode(':', str_split($mac, 2)));
    }
}
