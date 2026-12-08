<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Asterisk\ConfigValue;
use Tx9\Http\Request;
use Tx9\Telephony\EmergencyNumbers;
use Tx9\Telephony\ExtensionNumber;
use Tx9\Telephony\SecretGenerator;
use InvalidArgumentException;

/**
 * Standortverbindungen (F-ADM-09): eine zweite Telefonanlage (z. B. TX9 in
 * einer Filiale) per SIP verbinden. Nebenstellen der Gegenstelle sind über
 * eine Vorwahl oder ihren Nummernbereich direkt wählbar; Anrufe von dort
 * dürfen nur interne Ziele erreichen, außer es ist ausdrücklich erlaubt.
 */
final class SiteLinksModule extends Module
{
    public function path(): string
    {
        return '/bridges';
    }

    public function title(): string
    {
        return t('Standortverbindungen');
    }

    public function singular(): string
    {
        return t('Standortverbindung');
    }

    public function table(): string
    {
        return 'site_links';
    }

    public function auditType(): string
    {
        return 'site_link';
    }

    public function description(): string
    {
        return t(
            'Verbindet diese Anlage mit einer anderen am zweiten Standort. Beide Seiten tragen die Adresse der '
                . 'jeweils anderen ein; die Zugangsdaten für die Gegenstelle stehen im Formular.',
        );
    }

    public function fields(): array
    {
        $remote = t('Gegenstelle');
        $numbers = t('Rufnummern');
        $access = t('Zugang');
        $mesh = t('Knotenverbund');

        return [
            new Field(
                'name',
                t('Name'),
                required: true,
                max: 64,
                section: $remote,
                placeholder: t('z. B. Filiale Graz'),
            ),
            new Field(
                'host',
                t('Adresse der Gegenstelle'),
                required: true,
                max: 255,
                section: $remote,
                placeholder: 'graz.firma.at'
            ),
            new Field('port', t('Port'), 'number', default: '5060', min: 1, max: 65535, section: $remote),
            new Field(
                'transport',
                t('Transport'),
                'select',
                options: ['udp' => 'UDP', 'tcp' => 'TCP', 'tls' => 'TLS'],
                default: 'udp',
                section: $remote
            ),
            new Field('enabled', t('Aktiv'), 'checkbox', default: '1', section: $remote),
            new Field(
                'mesh',
                t('TX9-Knoten im Verbund (Nummern und Ausfall automatisch)'),
                'checkbox',
                section: $mesh,
                hint: t('Die Gegenstelle meldet ihre Nummernbereiche selbst; Vorwahl, Nummernbereich und Zugang '
                    . 'unten werden dann nicht gebraucht. Einstellungen unter Knotenverbund.'),
            ),
            new Field(
                'mesh_cost',
                t('Kosten der Verbindung'),
                'number',
                default: '10',
                min: 1,
                max: 1000,
                section: $mesh,
                hint: t('Kleiner = bevorzugt, z. B. Glasfaser 10, Richtfunk 50, Satellit 200.'),
            ),
            new Field(
                'mesh_url',
                t('Webadresse der Gegenstelle'),
                max: 255,
                section: $mesh,
                placeholder: 'https://10.0.0.12',
                hint: t('Leer = https:// und die Adresse oben.'),
            ),
            new Field(
                'dial_prefix',
                t('Vorwahl'),
                max: 4,
                section: $numbers,
                placeholder: '8',
                hint: t('Z. B. 8: 8201 ruft Nebenstelle 201 am anderen Standort. Leer = Nummernbereich direkt wählen.')
            ),
            new Field(
                'number_start',
                t('Nummernbereich beginnt mit'),
                max: 4,
                section: $numbers,
                placeholder: '2',
                hint: t('Erste Ziffern der Nebenstellen dort, z. B. 2 für 200–299')
            ),
            new Field(
                'number_length',
                t('Länge der Nebenstellen dort'),
                'number',
                default: '3',
                min: 2,
                max: 6,
                section: $numbers
            ),
            new Field(
                'strip_prefix',
                t('Vorwahl vor dem Weiterleiten entfernen'),
                'checkbox',
                default: '1',
                section: $numbers
            ),
            new Field(
                'allow_outbound',
                t('Gegenstelle darf über unsere Trunks nach außen telefonieren'),
                'checkbox',
                section: $numbers,
                hint: t('Nur Inland und Mobilnetz, Notrufe immer.')
            ),
            new Field(
                'remote_username',
                t('Benutzername bei der Gegenstelle'),
                max: 64,
                section: $access,
                nullable: false,
                hint: t('Steht dort im Formular dieser Verbindung')
            ),
            new Field('remote_secret', t('Passwort bei der Gegenstelle'), 'secret', section: $access),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'host' => t('Adresse'),
            'numbers' => t('Nummern'),
            'enabled' => t('Aktiv'),
        ];
    }

    public function cell(string $column, array $row): string
    {
        if ($column === 'numbers') {
            return (int) ($row['mesh'] ?? 0) === 1 ? t('Knotenverbund') : self::pattern($row);
        }

        return parent::cell($column, $row);
    }

    /**
     * Wählmuster in lesbarer Form, z. B. "8 + 2XX".
     *
     * @param array<string, mixed> $row
     */
    public static function pattern(array $row): string
    {
        $rest = (int) $row['number_length'] - strlen((string) $row['number_start']);

        return ($row['dial_prefix'] !== '' ? $row['dial_prefix'] . ' + ' : '')
            . $row['number_start'] . str_repeat('X', max(0, $rest));
    }

    public function formNotice(?array $row): string
    {
        if ($row === null || (int) ($row['mesh'] ?? 0) === 1) {
            return '';
        }

        return t('Zugang für die Gegenstelle: Benutzername {user}, Passwort {secret}', [
            'user' => self::localUsername($row),
            'secret' => (string) $row['local_secret'],
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function localUsername(array $row): string
    {
        return 'tx9-site-' . (int) $row['id'];
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $values['host'] = ConfigValue::host((string) $values['host']);
        $url = trim((string) ($values['mesh_url'] ?? ''));
        if ($url !== '' && !preg_match('#^https?://[A-Za-z0-9.\[\]:-]+(/[A-Za-z0-9._/-]*)?$#', $url)) {
            throw new InvalidArgumentException(t('Die Webadresse muss mit http:// oder https:// beginnen.'));
        }
        if ((int) ($values['mesh'] ?? 0) === 1) {
            if ($existing === null) {
                $values['local_secret'] = SecretGenerator::generate();
            }
            // Nummern meldet der Knoten selbst; Felder bleiben für einen späteren Wechsel erhalten
            if ($values['dial_prefix'] === '' && $values['number_start'] === '') {
                return $values;
            }
        }
        foreach (['dial_prefix', 'number_start'] as $column) {
            if ($values[$column] !== '' && !ctype_digit((string) $values[$column])) {
                throw new InvalidArgumentException(t('Vorwahl und Nummernbereich bestehen nur aus Ziffern.'));
            }
        }
        if ($values['dial_prefix'] === '' && $values['number_start'] === '') {
            throw new InvalidArgumentException(t('Bitte eine Vorwahl oder den Beginn des Nummernbereichs angeben.'));
        }
        if (strlen((string) $values['number_start']) >= (int) $values['number_length']) {
            throw new InvalidArgumentException(
                t('Der Nummernbereich muss kürzer als die Länge der Nebenstellen sein.'),
            );
        }
        if (str_starts_with($values['dial_prefix'] . $values['number_start'], '0')) {
            throw new InvalidArgumentException(t('Die Nummern dürfen nicht mit 0 beginnen (Amtsholung).'));
        }
        foreach (EmergencyNumbers::numbers($this->pdo) as $emergency) {
            if (str_starts_with($emergency, $values['dial_prefix'] . $values['number_start'])) {
                throw new InvalidArgumentException(
                    t('Die Nummern überschneiden sich mit dem Notruf {number}.', ['number' => $emergency]),
                );
            }
        }
        if ($values['remote_username'] !== '') {
            ConfigValue::identifier((string) $values['remote_username']);
        }
        if ($existing === null) {
            $values['local_secret'] = SecretGenerator::generate();
        }

        return $values;
    }

    public function auditValues(array $row): array
    {
        unset($row['local_secret'], $row['remote_secret']);

        return parent::auditValues($row);
    }
}
