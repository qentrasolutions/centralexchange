<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Http\Request;
use Cenx\Telephony\Destination;
use Cenx\Telephony\FeatureCodes;
use Cenx\Telephony\InternalNumbers;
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

    public function fields(): array
    {
        $general = t('Allgemein');
        $wait = t('Warten');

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
                'max_wait_seconds',
                t('Höchstwartezeit (Sekunden)'),
                'number',
                default: '300',
                min: 10,
                max: 3600,
                section: $wait
            ),
            new Field('fallback', t('Ziel nach Höchstwartezeit'), 'destination', section: $wait),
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
        ];
    }

    protected function decorate(array $row): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM queue_members WHERE queue_id = ?');
        $stmt->execute([(int) $row['id']]);
        $row['member_count'] = (string) $stmt->fetchColumn();

        return $row;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $values['number'] = (new InternalNumbers($this->pdo))
            ->assertFree((string) $values['number'], 'queues', $existing === null ? null : (int) $existing['id']);
        if ($values['moh_prompt_id'] !== null) {
            $values['moh_prompt_id'] = (int) $values['moh_prompt_id'];
        }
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
