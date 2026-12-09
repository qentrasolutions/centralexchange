<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Asterisk\ConfigGenerator;
use Tx9\Asterisk\ConfigValue;
use Tx9\Http\Request;
use Tx9\Pbx\PbxEngine;
use Tx9\Telephony\Destination;
use InvalidArgumentException;
use PDO;

/**
 * SIP-Trunks (F-TEL-02, F-TEL-06, F-TEL-07, S-01, S-02). Die Rufnummern des
 * Anschlusses werden unter „Eingehende Regeln“ gepflegt.
 */
final class TrunksModule extends Module
{
    /** @var array<string, bool>|null */
    private ?array $states = null;

    public function __construct(PDO $pdo, private readonly ?PbxEngine $engine = null)
    {
        parent::__construct($pdo);
    }

    public function path(): string
    {
        return '/trunks';
    }

    public function title(): string
    {
        return t('SIP-Trunks');
    }

    public function singular(): string
    {
        return t('SIP-Trunk');
    }

    public function table(): string
    {
        return 'trunks';
    }

    public function auditType(): string
    {
        return 'trunk';
    }

    public function description(): string
    {
        return t(
            'Ausgehende Gespräche laufen nach den ausgehenden Regeln über die Trunks. Ohne Regel werden alle aktiven '
                . 'Trunks nach Priorität versucht; fällt einer technisch aus, kommt der nächste dran.',
        );
    }

    protected function searchColumns(): array
    {
        return ['name', 'provider', 'host'];
    }

    protected function orderBy(): string
    {
        return 'priority, id';
    }

    public function fields(): array
    {
        $connection = t('Verbindung');
        $auth = t('Anmeldung');
        $routing = t('Wahl und Rufnummern');
        $forward = t('Weiterleiten an');
        $schedules = ['' => t('– immer geöffnet –')];
        foreach ($this->pdo->query('SELECT id, name FROM schedules ORDER BY name')->fetchAll() as $s) {
            $schedules[(string) $s['id']] = (string) $s['name'];
        }

        return [
            new Field(
                'template',
                t('Vorlage'),
                'custom',
                partial: 'trunk-template',
                section: $connection,
            ),
            new Field('name', t('Name'), required: true, max: 64, section: $connection),
            new Field('provider', t('Anbieter'), max: 128, section: $connection),
            new Field(
                'host',
                t('SIP-Server'),
                required: true,
                max: 255,
                section: $connection,
                placeholder: 'sip.provider.at',
            ),
            new Field('port', t('Port'), 'number', default: '5060', min: 1, max: 65535, section: $connection),
            new Field(
                'transport',
                t('Transport'),
                'select',
                options: ['udp' => 'UDP', 'tcp' => 'TCP', 'tls' => 'TLS'],
                default: 'udp',
                section: $connection
            ),
            new Field('outbound_proxy', t('Outbound-Proxy'), max: 255, section: $connection, nullable: true),
            new Field(
                'codecs',
                t('Codecs'),
                default: 'alaw,g722,opus',
                max: 128,
                section: $connection,
                hint: t(
                    'In Reihenfolge, durch Komma getrennt. Welche Codecs Asterisk umkodieren kann '
                        . 'und wo umkodiert wird, zeigt Einstellungen > Codecs.',
                )
            ),
            new Field(
                'srtp',
                t('Medien verschlüsseln (SRTP)'),
                'checkbox',
                section: $connection,
                hint: t('Meist zusammen mit TLS; nur einschalten, wenn der Anbieter SRTP unterstützt.'),
            ),
            new Field(
                't38',
                t('Fax über T.38'),
                'checkbox',
                section: $connection,
                hint: t(
                    'Nur einschalten, wenn der Anbieter T.38 unterstützt. Ohne T.38 gehen Faxe als Audio über '
                        . 'G.711 (A-law/µ-law muss bei den Codecs stehen).',
                ),
            ),
            new Field('enabled', t('Aktiv'), 'checkbox', default: '1', section: $connection),
            new Field('auth_mode', t('Anmeldung beim Anbieter'), 'select', options: [
                'register' => t('Registrierung mit Benutzername und Passwort'),
                'ip' => t('Nur IP-Adresse (ohne Registrierung)'),
            ], default: 'register', section: $auth),
            new Field('username', t('Benutzername'), max: 128, section: $auth, nullable: true),
            new Field('secret', t('Passwort'), 'secret', section: $auth),
            new Field(
                'from_user',
                t('From-User'),
                max: 128,
                section: $auth,
                nullable: true,
                hint: t('Nur wenn der Anbieter es verlangt')
            ),
            new Field('from_domain', t('From-Domain'), max: 255, section: $auth, nullable: true),
            new Field(
                'caller_id_number',
                t('Standard-Anrufer-ID'),
                max: 32,
                section: $routing,
                nullable: true,
                placeholder: '+4312345678'
            ),
            new Field('dial_format', t('Rufnummernformat zum Anbieter'), 'select', options: [
                'national' => t('wie gewählt (0664 1234567)'),
                'e164' => t('international mit + (+43 664 1234567)'),
                'international' => t('international mit 00 (0043 664 1234567)'),
            ], default: 'national', section: $routing),
            new Field(
                'priority',
                t('Priorität'),
                'number',
                default: '10',
                min: 1,
                max: 999,
                section: $routing,
                hint: t('Kleinere Zahl wird zuerst verwendet')
            ),
            new Field(
                'max_channels',
                t('Gleichzeitige Gespräche'),
                'number',
                default: '0',
                min: 0,
                max: 9999,
                section: $routing,
                hint: t('0 = unbegrenzt')
            ),
            new Field(
                'is_emergency_trunk',
                t('Notruf-Trunk'),
                'checkbox',
                section: $routing,
                hint: t(
                    'Notrufe gehen zuerst über diesen Trunk, wenn bei der Notrufnummer keine Trunks eingestellt sind.',
                )
            ),
            new Field('record_calls', t('Gespräche aufzeichnen'), 'checkbox', section: $routing),
            new Field(
                'main_number',
                t('Trunk-Stammrufnummer'),
                max: 32,
                section: $forward,
                nullable: true,
                placeholder: '+43 1 2345678',
                hint: t(
                    'Anrufe auf die Stammrufnummer und auf Nummern dieses Trunks ohne eigene eingehende Regel '
                        . 'gehen an das Rufziel unten. Eingehende Regeln für einzelne Rufnummern haben Vorrang.',
                ),
            ),
            new Field(
                'inbound',
                t('Rufziel während der Geschäftszeiten'),
                'destination',
                section: $forward,
                hint: t('„Auflegen“ weist diese Anrufe ab (wie bisher).'),
            ),
            new Field(
                'inbound_closed',
                t('Rufziel außerhalb der Geschäftszeiten'),
                'destination',
                section: $forward,
                hint: t('Gilt nur mit Geschäftszeiten, auch im Nachtbetrieb (Tag/Nacht-Umschaltung).'),
            ),
            new Field(
                'inbound_schedule_id',
                t('Geschäftszeiten für diesen Trunk'),
                'select',
                options: $schedules,
                nullable: true,
                section: $forward,
                hint: t('Öffnungszeiten, Pausen und Feiertage stehen unter Eingehende Regeln > Geschäftszeiten.'),
            ),
            new Field(
                'holiday_prompt_id',
                t('Feiertagsansage'),
                'select',
                options: PromptsModule::choices($this->pdo, 'prompt', t('– keine –')),
                nullable: true,
                section: $forward,
                hint: t(
                    'An Feiertagen und Schließtagen der Geschäftszeiten abspielen, danach geht der Anruf an das '
                        . 'Rufziel außerhalb der Geschäftszeiten. Eine eigene Ansage des Feiertags hat Vorrang.',
                ),
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'host' => t('SIP-Server'),
            'priority' => t('Priorität'),
            'numbers' => t('Rufnummern'),
            'inbound' => t('Rufziel'),
            'state' => t('Status'),
            'enabled' => t('Aktiv'),
        ];
    }

    protected function decorate(array $row): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM dids WHERE trunk_id = ?');
        $stmt->execute([(int) $row['id']]);
        $row['numbers'] = (string) $stmt->fetchColumn();

        return $row;
    }

    public function cell(string $column, array $row): string
    {
        if ($column === 'inbound') {
            $target = Destination::fromRow($row, 'inbound');
            if ($target->type === Destination::HANGUP && $row['inbound_schedule_id'] === null) {
                return '–';
            }
            $text = Destination::describe($target, $this->pdo);
            if ($row['inbound_schedule_id'] !== null) {
                $text .= ' · ' . t('sonst') . ' '
                    . Destination::describe(Destination::fromRow($row, 'inbound_closed'), $this->pdo);
            }

            return $text;
        }
        if ($column === 'state') {
            if ($this->states === null) {
                $this->states = $this->engine?->trunkStates() ?? [];
            }
            $name = ConfigGenerator::trunkName($row);
            if (!array_key_exists($name, $this->states)) {
                return '–';
            }

            return $this->states[$name] ? t('verbunden') : t('nicht verbunden');
        }

        return parent::cell($column, $row);
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $values['host'] = ConfigValue::host((string) $values['host']);
        foreach (['from_domain', 'outbound_proxy'] as $column) {
            if ($values[$column] !== null) {
                $values[$column] = ConfigValue::host((string) $values[$column]);
            }
        }
        if ($values['from_user'] !== null) {
            ConfigValue::identifier((string) $values['from_user']);
        }
        $values['codecs'] = ConfigValue::codecs((string) $values['codecs']);
        if ($values['codecs'] === '') {
            throw new InvalidArgumentException(t('Bitte mindestens einen Codec angeben.'));
        }
        if ($values['caller_id_number'] !== null) {
            $values['caller_id_number'] = (string) preg_replace(
                '/[\s\/()-]/',
                '',
                (string) $values['caller_id_number'],
            );
            ConfigValue::number($values['caller_id_number']);
        }
        if ($values['main_number'] !== null) {
            $values['main_number'] = InboundRulesModule::normalize((string) $values['main_number']);
        }
        if ($values['inbound_schedule_id'] !== null) {
            $values['inbound_schedule_id'] = (int) $values['inbound_schedule_id'];
        }
        if ($values['holiday_prompt_id'] !== null) {
            if ($values['inbound_schedule_id'] === null) {
                throw new InvalidArgumentException(
                    t('Die Feiertagsansage braucht Geschäftszeiten: erst dort stehen die Feiertage.'),
                );
            }
            $values['holiday_prompt_id'] = (int) $values['holiday_prompt_id'];
        }
        if ($values['srtp'] === 1 && $values['transport'] === 'udp') {
            throw new InvalidArgumentException(t('SRTP braucht den Transport TLS (oder TCP).'));
        }
        if ($values['auth_mode'] === 'register') {
            $secret = $values['secret'] ?? ($existing['secret'] ?? '');
            if ($values['username'] === null || (string) $secret === '') {
                throw new InvalidArgumentException(t('Für die Registrierung braucht es Benutzername und Passwort.'));
            }
            ConfigValue::identifier((string) $values['username']);
        }
        if (isset($values['secret']) && $values['secret'] === '') {
            $values['secret'] = null;
        }

        return $values;
    }

    protected function assertDeletable(int $id): void
    {
        $stmt = $this->pdo->prepare('SELECT number FROM dids WHERE trunk_id = ?');
        $stmt->execute([$id]);
        $numbers = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if ($numbers !== []) {
            throw new InvalidArgumentException(t('Zuerst die eingehenden Regeln dieses Trunks löschen: {list}', [
                'list' => implode(', ', array_slice($numbers, 0, 5)),
            ]));
        }
    }

    public function auditValues(array $row): array
    {
        unset($row['secret'], $row['numbers']);

        return parent::auditValues($row);
    }
}
