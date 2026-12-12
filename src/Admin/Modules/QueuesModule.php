<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Http\Request;
use Tx9\Telephony\Destination;
use Tx9\Telephony\FeatureCodes;
use Tx9\Telephony\InternalNumbers;
use InvalidArgumentException;

/**
 * Warteschlangen (F-ACD-05, F-ACD-06): Ansage der Position, Wartemusik,
 * Höchstwartezeit mit Überlaufziel, Nachbearbeitungszeit. Agenten melden sich
 * mit *45<Nummer> an und *46<Nummer> ab, feste Mitglieder sind immer angemeldet.
 */
final class QueuesModule extends Module
{
    public function path(): string
    {
        return '/queues';
    }

    public function title(): string
    {
        return t('Warteschlangen');
    }

    public function singular(): string
    {
        return t('Warteschlange');
    }

    public function table(): string
    {
        return 'queues';
    }

    public function auditType(): string
    {
        return 'queue';
    }

    /** @return array<string, string> */
    public function tabs(): array
    {
        return self::sectionTabs();
    }

    /**
     * @return array<string, string>
     */
    public static function sectionTabs(): array
    {
        return [
            '/queues' => t('Warteschlangen'),
            '/queues/live' => t('Live-Ansicht'),
        ];
    }

    public function description(): string
    {
        return t(
            'Anrufer warten mit Musik, bis ein Agent frei ist. Agenten melden sich am Telefon mit {login} und der '
                . 'Nummer der Schlange an und mit {logout} wieder ab.',
            [
                'login' => $this->featureCode(FeatureCodes::QUEUE_LOGIN),
                'logout' => $this->featureCode(FeatureCodes::QUEUE_LOGOUT),
            ],
        );
    }

    /**
     * @return array<string, string>
     */
    public static function strategies(): array
    {
        return [
            'rrmemory' => t('reihum'),
            'leastrecent' => t('am längsten ohne Anruf zuerst'),
            'fewestcalls' => t('wenigste Anrufe zuerst'),
            'linear' => t('feste Reihenfolge'),
            'ringall' => t('alle gleichzeitig'),
            'random' => t('zufällig'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function callbackKeys(): array
    {
        $keys = [];
        foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '*', '#'] as $key) {
            $keys[$key] = $key;
        }

        return $keys;
    }

    public function fields(): array
    {
        $general = t('Allgemein');
        $wait = t('Warten');
        $callback = t('Rückruf');

        return [
            new Field('name', t('Name'), required: true, max: 64, section: $general),
            new Field('number', t('Interne Nummer'), required: true, max: 6, section: $general),
            new Field(
                'strategy',
                t('Verteilung'),
                'select',
                options: self::strategies(),
                default: 'rrmemory',
                section: $general,
            ),
            new Field(
                'agent_ring_seconds',
                t('Klingeldauer je Agent (Sekunden)'),
                'number',
                default: '15',
                min: 5,
                max: 120,
                section: $general
            ),
            new Field(
                'wrapup_seconds',
                t('Nachbearbeitungszeit (Sekunden)'),
                'number',
                default: '10',
                min: 0,
                max: 600,
                section: $general
            ),
            new Field('record_calls', t('Gespräche aufzeichnen'), 'checkbox', section: $general),
            new Field(
                'members',
                t('Feste Agenten'),
                'members',
                options: ['table' => 'queue_members', 'key' => 'queue_id'],
                section: $general,
                hint: t('Die Nummer ist die Priorität: niedrigere Nummern bekommen Anrufe zuerst.')
            ),
            new Field(
                'moh_prompt_id',
                t('Wartemusik'),
                'select',
                options: PromptsModule::choices($this->pdo, 'moh', t('Standard')),
                nullable: true,
                section: $wait
            ),
            new Field(
                'join_prompt_id',
                t('Begrüßung beim Eintritt'),
                'select',
                options: PromptsModule::choices($this->pdo, 'prompt', t('– keine –')),
                nullable: true,
                section: $wait
            ),
            new Field(
                'periodic_prompt_id',
                t('Wiederkehrende Ansage'),
                'select',
                options: PromptsModule::choices($this->pdo, 'prompt', t('– keine –')),
                nullable: true,
                section: $wait,
                hint: t('z. B. „Alle Mitarbeiter sind im Gespräch, bitte bleiben Sie dran.“')
            ),
            new Field(
                'periodic_seconds',
                t('Wiederkehrende Ansage alle … Sekunden'),
                'number',
                default: '60',
                min: 15,
                max: 600,
                section: $wait
            ),
            new Field('announce_position', t('Position ansagen'), 'checkbox', default: '1', section: $wait),
            new Field(
                'announce_frequency',
                t('Ansage alle … Sekunden'),
                'number',
                default: '60',
                min: 15,
                max: 600,
                section: $wait
            ),
            new Field(
                'announce_holdtime',
                t('Voraussichtliche Wartezeit ansagen'),
                'checkbox',
                section: $wait,
                hint: t('Asterisk schätzt die Wartezeit aus den letzten Gesprächen und sagt sie mit der Position an.'),
            ),
            new Field(
                'max_wait_seconds',
                t('Höchstwartezeit (Sekunden)'),
                'number',
                default: '300',
                min: 10,
                max: 3600,
                section: $wait
            ),
            new Field('fallback', t('Ziel nach Höchstwartezeit'), 'destination', section: $wait),
            new Field(
                'callback_enabled',
                t('Rückruf statt Warten anbieten'),
                'checkbox',
                section: $callback,
                hint: t(
                    'Wer wartet, drückt eine Taste und legt auf. Der Platz in der Schlange bleibt erhalten: '
                        . 'Ist der Anrufer an der Reihe, klingelt es beim Agenten, und die Anlage wählt dann die '
                        . 'Nummer des Anrufers.',
                ),
            ),
            new Field(
                'callback_key',
                t('Taste'),
                'select',
                options: self::callbackKeys(),
                default: '1',
                section: $callback,
            ),
            new Field(
                'callback_offer_seconds',
                t('Angebot alle … Sekunden'),
                'number',
                default: '30',
                min: 10,
                max: 600,
                section: $callback,
                hint: t(
                    'Der Anrufer bleibt dabei in der Schlange. Die Taste wirkt während der ganzen Wartezeit. Mit '
                        . 'einer wiederkehrenden Ansage wechseln sich beide ab.',
                ),
            ),
            new Field(
                'callback_prompt_id',
                t('Ansage mit dem Angebot'),
                'select',
                options: PromptsModule::choices($this->pdo, 'prompt', t('– Systemansage –')),
                nullable: true,
                section: $callback,
                hint: t('z. B. „Wenn Sie zurückgerufen werden möchten, drücken Sie die 1.“'),
            ),
            new Field(
                'callback_confirm_prompt_id',
                t('Bestätigung nach der Anforderung'),
                'select',
                options: PromptsModule::choices($this->pdo, 'prompt', t('– Systemansage –')),
                nullable: true,
                section: $callback,
                hint: t('z. B. „Vielen Dank, wir rufen Sie zurück, sobald Sie an der Reihe sind.“'),
            ),
            new Field(
                'callback_attempts',
                t('Versuche, den Anrufer zu erreichen'),
                'number',
                default: '3',
                min: 1,
                max: 10,
                section: $callback,
            ),
            new Field(
                'callback_retry_seconds',
                t('Pause zwischen den Versuchen (Sekunden)'),
                'number',
                default: '120',
                min: 30,
                max: 3600,
                section: $callback,
            ),
            new Field(
                'callback_expire_minutes',
                t('Rückruf verfällt nach … Minuten ohne freien Agenten'),
                'number',
                default: '120',
                min: 5,
                max: 1440,
                section: $callback,
            ),
            new Field(
                'callback_permission',
                t('Rückruf erlaubt nach'),
                'select',
                options: ExtensionsModule::permissionLabels(),
                default: 'national',
                section: $callback,
            ),
            new Field(
                'callback_caller_id',
                t('Rufnummer beim Rückruf'),
                max: 32,
                nullable: true,
                placeholder: '+4312345678',
                section: $callback,
                hint: t('Leer = Standard-Rufnummer des Trunks.'),
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'number' => t('Nummer'),
            'strategy' => t('Verteilung'),
            'member_count' => t('Feste Agenten'),
            'max_wait_seconds' => t('Höchstwartezeit'),
            'fallback' => t('Danach'),
            'callback' => t('Rückruf'),
        ];
    }

    protected function decorate(array $row): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM queue_members WHERE queue_id = ?');
        $stmt->execute([(int) $row['id']]);
        $row['member_count'] = (string) $stmt->fetchColumn();
        $row['callback'] = (int) ($row['callback_enabled'] ?? 0) === 1
            ? t('Taste {key}', ['key' => (string) $row['callback_key']])
            : t('aus');

        return $row;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $values['number'] = (new InternalNumbers($this->pdo))
            ->assertFree((string) $values['number'], 'queues', $existing === null ? null : (int) $existing['id']);
        foreach (['moh_prompt_id', 'callback_prompt_id', 'callback_confirm_prompt_id'] as $prompt) {
            if (($values[$prompt] ?? null) !== null) {
                $values[$prompt] = (int) $values[$prompt];
            }
        }
        if (!isset(self::callbackKeys()[(string) ($values['callback_key'] ?? '')])) {
            $values['callback_key'] = '1';
        }
        if (!isset(ExtensionsModule::permissionLabels()[(string) ($values['callback_permission'] ?? '')])) {
            $values['callback_permission'] = 'national';
        }
        $cid = (string) preg_replace('/[\s\/-]/', '', (string) ($values['callback_caller_id'] ?? ''));
        if ($cid !== '' && !preg_match('/^\+?[0-9]{3,20}$/', $cid)) {
            throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $cid]));
        }
        $values['callback_caller_id'] = $cid === '' ? null : $cid;
        if (
            $existing !== null && $values['fallback_type'] === Destination::QUEUE
            && (int) $values['fallback_id'] === (int) $existing['id']
        ) {
            throw new InvalidArgumentException(t('Eine Warteschlange kann nicht auf sich selbst überlaufen.'));
        }

        return $values;
    }

    protected function assertDeletable(int $id): void
    {
        self::failIfUsed(Destination::usages($this->pdo, Destination::QUEUE, $id));
    }
}
