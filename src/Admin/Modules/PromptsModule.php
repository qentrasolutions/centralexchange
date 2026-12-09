<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Asterisk\FeatureGenerator;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\AudioFile;
use Tx9\Telephony\Destination;
use Tx9\Telephony\FeatureCodes;
use Tx9\Telephony\PromptInbox;
use InvalidArgumentException;
use PDO;

/**
 * Ansagen-Bibliothek: Ansagen für Sprachmenüs, Begrüßungen, Tag/Nacht,
 * Klingelgruppen, Warteschlangen und Aufzeichnungshinweis sowie eigene
 * Wartemusik (F-ACD-01, F-TEL-10). Hochladen als Datei, Aufnahme im Browser
 * oder per Telefon (*77). Die Audiodaten liegen in der Datenbank und werden
 * beim Übernehmen für Asterisk ausgeschrieben.
 */
final class PromptsModule extends Module
{
    private readonly PromptInbox $inbox;

    public function __construct(
        PDO $pdo,
        private readonly AudioFile $audio = new AudioFile(),
        ?PromptInbox $inbox = null,
    ) {
        parent::__construct($pdo);
        $this->inbox = $inbox ?? new PromptInbox($pdo, FeatureGenerator::DEFAULT_PROMPT_INBOX_DIR, $audio);
    }

    public function inbox(): PromptInbox
    {
        return $this->inbox;
    }

    public function path(): string
    {
        return '/prompts';
    }

    public function title(): string
    {
        return t('Sprachmenü (IVR)');
    }

    public function singular(): string
    {
        return t('Ansage');
    }

    public function table(): string
    {
        return 'prompts';
    }

    public function auditType(): string
    {
        return 'prompt';
    }

    public function description(): string
    {
        return t(
            'Ansagen für Sprachmenüs, Begrüßungen, Tag/Nacht, Klingelgruppen, Warteschlangen und den Hinweis auf '
                . 'Aufzeichnungen, außerdem eigene Wartemusik. Hochladen, im Browser aufnehmen oder per Telefon '
                . 'aufnehmen (siehe unten).',
        );
    }

    public function tabs(): array
    {
        return IvrModule::sectionTabs();
    }

    public function rows(string $search = ''): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, kind, description, source, sample_rate, duration_ms, created_at, updated_at FROM prompts'
            . ($search !== '' ? ' WHERE name LIKE ? OR description LIKE ?' : '') . ' ORDER BY kind, name',
        );
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $stmt->execute($search !== '' ? [$like, $like] : []);

        return $stmt->fetchAll();
    }

    public function fields(): array
    {
        return [
            new Field('name', t('Name'), required: true, max: 64),
            new Field('kind', t('Verwendung'), 'select', options: [
                'prompt' => t('Ansage'),
                'moh' => t('Wartemusik'),
            ], default: 'prompt'),
            new Field(
                'description',
                t('Beschreibung'),
                max: 255,
                placeholder: t('z. B. Begrüßung Zentrale, Text der Ansage'),
            ),
            new Field('audio', t('Audiodatei'), 'custom', partial: 'upload'),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'id' => t('Nr.'),
            'kind' => t('Verwendung'),
            'source' => t('Herkunft'),
            'duration' => t('Länge'),
            'updated_at' => t('Geändert'),
        ];
    }

    public function cell(string $column, array $row): string
    {
        if ($column === 'duration') {
            $seconds = (int) round((int) $row['duration_ms'] / 1000);

            return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
        }
        if ($column === 'source') {
            return self::sources()[(string) ($row['source'] ?? 'upload')] ?? '';
        }

        return parent::cell($column, $row);
    }

    /**
     * @return array<string, string>
     */
    public static function sources(): array
    {
        return [
            'upload' => t('Datei'),
            'browser' => t('Browser-Aufnahme'),
            'phone' => t('Telefonaufnahme'),
        ];
    }

    public function indexExtra(User $user): ?array
    {
        $stmt = $this->pdo->query(
            'SELECT number, display_name FROM extensions WHERE may_record_prompts = 1 AND enabled = 1 ORDER BY number',
        );

        $settings = new SettingsRepository($this->pdo);

        return ['prompts/help', [
            'defaultMoh' => (string) $settings->get('default_moh_id'),
            'mohChoices' => self::choices($this->pdo, 'moh', t('Mitgelieferte Musik von Asterisk')),
            'code' => FeatureCodes::fromSettings($settings->all())
                ->get(FeatureCodes::PROMPT_RECORD),
            'pending' => count($this->inbox->pending()),
            'recorders' => $stmt->fetchAll(),
        ]];
    }

    public function rowLinks(array $row, User $user): array
    {
        return [t('Anhören') => '/prompts/play?id=' . (int) $row['id']];
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $file = $request->file('audio');
        if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
            if ($existing === null) {
                throw new InvalidArgumentException(t('Bitte eine Audiodatei auswählen.'));
            }

            return $values;
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException(t('Das Hochladen ist fehlgeschlagen.'));
        }
        $audio = $this->audio->load($file['tmp_name'], $file['name']);
        $values['source'] = $request->input('recorded') === 'browser' ? 'browser' : 'upload';
        $values['audio'] = $audio['audio'];
        $values['sample_rate'] = $audio['rate'];
        $values['duration_ms'] = $audio['duration_ms'];
        $values['audio_hash'] = hash('sha256', $audio['audio']);

        return $values;
    }

    protected function assertDeletable(int $id): void
    {
        $used = Destination::usages($this->pdo, Destination::PROMPT, $id);
        foreach (
            [
            ['ivrs', 'prompt_id', 'name', t('Sprachmenü')],
            ['queues', 'moh_prompt_id', 'name', t('Warteschlange')],
            ['queues', 'join_prompt_id', 'name', t('Warteschlange')],
            ['queues', 'periodic_prompt_id', 'name', t('Warteschlange')],
            ['ring_groups', 'announce_prompt_id', 'name', t('Klingelgruppe')],
            ['dids', 'greeting_prompt_id', 'number', t('Eingehende Regel')],
            ['dids', 'closed_prompt_id', 'number', t('Eingehende Regel')],
            ['trunks', 'holiday_prompt_id', 'name', t('SIP-Trunk')],
            ['schedule_holidays', 'prompt_id', 'name', t('Feiertag')],
            ] as [$table, $column, $label, $what]
        ) {
            $stmt = $this->pdo->prepare("SELECT {$label} FROM {$table} WHERE {$column} = ?");
            $stmt->execute([$id]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $name) {
                $used[] = $what . ' ' . $name;
            }
        }
        $settings = new SettingsRepository($this->pdo);
        if ((string) $id === $settings->get('recording_announcement_id')) {
            $used[] = t('Hinweis auf Aufzeichnungen');
        }
        if ((string) $id === $settings->get('default_moh_id')) {
            $used[] = t('Standard-Wartemusik');
        }
        self::failIfUsed(array_values(array_unique($used)));
    }

    public function auditValues(array $row): array
    {
        unset($row['audio']);

        return parent::auditValues($row);
    }

    /**
     * @return array{audio: string, name: string}|null
     */
    public function audio(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT name, audio FROM prompts WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : ['audio' => (string) $row['audio'], 'name' => (string) $row['name']];
    }

    /**
     * @param 'prompt'|'moh'|null $kind
     * @return array<string, string> ID => Name
     */
    public static function choices(PDO $pdo, ?string $kind, string $none): array
    {
        $choices = ['' => $none];
        $stmt = $pdo->prepare(
            'SELECT id, name FROM prompts' . ($kind !== null ? ' WHERE kind = ?' : '') . ' ORDER BY name',
        );
        $stmt->execute($kind !== null ? [$kind] : []);
        foreach ($stmt->fetchAll() as $row) {
            $choices[(string) $row['id']] = (string) $row['name'];
        }

        return $choices;
    }
}
