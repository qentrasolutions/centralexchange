<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Telephony\AudioFile;
use InvalidArgumentException;
use PDO;

/**
 * Ansagen für Sprachmenüs und Aufzeichnungshinweis sowie eigene Wartemusik
 * (F-ACD-01, F-TEL-10). Die Audiodaten liegen in der Datenbank und werden
 * beim Übernehmen für Asterisk ausgeschrieben.
 */
final class PromptsModule extends Module
{
    public function __construct(PDO $pdo, private readonly AudioFile $audio = new AudioFile())
    {
        parent::__construct($pdo);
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
            'Ansagen für Sprachmenüs und den Hinweis auf Aufzeichnungen, außerdem eigene Wartemusik für '
                . 'Warteschlangen. Am besten WAV mit 8 kHz, 16 bit, mono; MP3 und andere Formate werden umgewandelt.',
        );
    }

    public function tabs(): array
    {
        return IvrModule::sectionTabs();
    }

    public function rows(string $search = ''): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, kind, sample_rate, duration_ms, created_at, updated_at FROM prompts'
            . ($search !== '' ? ' WHERE name LIKE ?' : '') . ' ORDER BY kind, name',
        );
        $stmt->execute($search !== '' ? ['%' . addcslashes($search, '%_\\') . '%'] : []);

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
            new Field('audio', t('Audiodatei'), 'custom', partial: 'upload'),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'kind' => t('Verwendung'),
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

        return parent::cell($column, $row);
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
        $values['audio'] = $audio['audio'];
        $values['sample_rate'] = $audio['rate'];
        $values['duration_ms'] = $audio['duration_ms'];
        $values['audio_hash'] = hash('sha256', $audio['audio']);

        return $values;
    }

    protected function assertDeletable(int $id): void
    {
        $used = [];
        foreach (
            [
            ['ivrs', 'prompt_id', t('Sprachmenü')],
            ['queues', 'moh_prompt_id', t('Warteschlange')],
            ] as [$table, $column, $what]
        ) {
            $stmt = $this->pdo->prepare("SELECT name FROM {$table} WHERE {$column} = ?");
            $stmt->execute([$id]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $name) {
                $used[] = $what . ' ' . $name;
            }
        }
        if ((string) $id === (new \Cenx\Settings\SettingsRepository($this->pdo))->get('recording_announcement_id')) {
            $used[] = t('Hinweis auf Aufzeichnungen');
        }
        self::failIfUsed($used);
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
