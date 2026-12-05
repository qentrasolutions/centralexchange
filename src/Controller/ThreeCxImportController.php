<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Asterisk\AsteriskConfigurator;
use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Import\ThreeCx\Importer;
use Cenx\Import\ThreeCx\PendingImport;
use Cenx\View\View;
use InvalidArgumentException;
use RuntimeException;

/**
 * Backup und Wiederherstellung > Aus 3CX übernehmen: 3CX-Sicherung (v18)
 * hochladen, Vorschau mit Auswahl, Übernahme und Bericht über alles, was
 * nicht übertragbar ist.
 */
final class ThreeCxImportController
{
    public function __construct(
        private readonly PendingImport $pending,
        private readonly Importer $importer,
        private readonly AsteriskConfigurator $asterisk,
        private readonly AuditLogger $audit,
        private readonly View $view,
    ) {
    }

    public function show(Request $request, User $user, ?string $error = null, int $status = 200): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $snapshot = $this->pending->snapshot();
        $plan = $snapshot === null ? null : $this->importer->plan($snapshot);

        return new Response($this->view->render('backup/import-3cx', [
            'title' => t('Aus 3CX übernehmen'),
            'snapshot' => $snapshot,
            'plan' => $plan,
            'result' => $snapshot === null ? $this->pending->result() : null,
            'categories' => array_map(t(...), Importer::CATEGORIES),
            'uploadLimit' => self::uploadLimit(),
            'error' => $error,
        ], 'layout'), $status);
    }

    public function upload(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $file = $request->file('archive');
        if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return $this->show($request, $user, t('Bitte die 3CX-Sicherung (.zip) auswählen.'), 422);
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $tooLarge = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);

            return $this->show($request, $user, $tooLarge
                ? t('Die Datei ist größer als erlaubt ({limit}). Auf dem Server mit bin/cenx import:3cx <datei> '
                    . 'einlesen.', [
                    'limit' => self::uploadLimit(),
                ])
                : t('Hochladen fehlgeschlagen (Fehler {code}).', ['code' => $file['error']]), 422);
        }
        try {
            $snapshot = $this->pending->store($file['tmp_name'], $file['name'], $user->username);
        } catch (InvalidArgumentException | RuntimeException $e) {
            return $this->show($request, $user, $e->getMessage(), 422);
        } finally {
            @unlink($file['tmp_name']);
        }
        $this->audit->log($user->id, $user->username, 'import.3cx_upload', 'import', '3cx', [
            'version' => $snapshot['version'],
            'extensions' => count($snapshot['extensions']),
        ], $request->clientIp());

        return Response::redirect('/backup/import-3cx');
    }

    public function apply(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $snapshot = $this->pending->snapshot();
        if ($snapshot === null) {
            return Response::redirect('/backup/import-3cx');
        }
        $selected = array_values(array_filter(
            $request->inputArray('items'),
            static fn (mixed $key): bool => is_string($key) && $key !== '',
        ));
        if ($selected === []) {
            return $this->show($request, $user, t('Bitte mindestens einen Eintrag auswählen.'), 422);
        }
        $plan = $this->importer->plan($snapshot);
        $result = $this->importer->apply($snapshot, $selected, $this->pending->audioDir());
        $problems = null;
        if ($result['created'] !== []) {
            try {
                $this->asterisk->apply();
            } catch (RuntimeException $e) {
                $problems = 'Asterisk: ' . $e->getMessage();
            }
        }
        $this->pending->finish([
            'finished_at' => gmdate('Y-m-d H:i:s'),
            'file' => (string) ($snapshot['meta']['file'] ?? ''),
            'version' => (string) $snapshot['version'],
            'created' => $result['created'],
            'failed' => $result['failed'],
            'notes' => $result['notes'],
            'report' => $plan['report'],
            'item_notes' => self::itemNotes($plan, $result['created']),
            'asterisk' => $problems,
        ]);
        $counts = [];
        foreach ($result['created'] as $row) {
            $counts[$row['category']] = ($counts[$row['category']] ?? 0) + 1;
        }
        $this->audit->log($user->id, $user->username, 'import.3cx_apply', 'import', '3cx', [
            'created' => $counts,
            'failed' => count($result['failed']),
        ], $request->clientIp());

        return Response::redirect('/backup/import-3cx');
    }

    public function discard(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $this->pending->clear();

        return Response::redirect('/backup/import-3cx');
    }

    /**
     * Bericht als Textdatei: was übernommen wurde, was nicht und was zu prüfen ist.
     */
    public function report(Request $request, User $user): Response
    {
        if (($denied = $this->deny($user)) !== null) {
            return $denied;
        }
        $snapshot = $this->pending->snapshot();
        $lines = [];
        if ($snapshot !== null) {
            $plan = $this->importer->plan($snapshot);
            $lines[] = t('3CX-Import: Vorschau') . ' · 3CX ' . $snapshot['version'];
            $lines[] = '';
            foreach ($plan['categories'] as $category => $items) {
                if ($items === []) {
                    continue;
                }
                $lines[] = '## ' . t(Importer::CATEGORIES[$category]);
                foreach ($items as $item) {
                    $lines[] = '- [' . self::statusLabel($item['status']) . '] ' . $item['label'];
                    foreach ($item['notes'] as $note) {
                        $lines[] = '    ' . $note;
                    }
                }
                $lines[] = '';
            }
            $report = $plan['report'];
        } else {
            $result = $this->pending->result();
            if ($result === null) {
                return Response::redirect('/backup/import-3cx');
            }
            $lines[] = t('3CX-Import: Ergebnis') . ' · 3CX ' . $result['version']
                . ' · ' . $result['finished_at'] . ' UTC';
            $lines[] = '';
            $lines[] = '## ' . t('Übernommen');
            foreach ($result['created'] as $row) {
                $lines[] = '- ' . t(Importer::CATEGORIES[$row['category']] ?? $row['category']) . ': ' . $row['label'];
                foreach ($result['item_notes'][$row['label']] ?? [] as $note) {
                    $lines[] = '    ' . $note;
                }
            }
            if ($result['failed'] !== []) {
                $lines[] = '';
                $lines[] = '## ' . t('Nicht übernommen');
                foreach ($result['failed'] as $row) {
                    $lines[] = '- ' . $row['label'] . ': ' . $row['reason'];
                }
            }
            if ($result['notes'] !== []) {
                $lines[] = '';
                $lines[] = '## ' . t('Bitte prüfen');
                foreach ($result['notes'] as $note) {
                    $lines[] = '- ' . $note;
                }
            }
            $lines[] = '';
            $report = $result['report'];
        }
        $lines[] = '## ' . t('Nicht übertragbar');
        foreach ($report as $row) {
            $lines[] = '- ' . $row['area'] . ': ' . $row['text'];
        }

        return new Response(implode("\n", $lines) . "\n", 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="3cx-import-bericht.txt"',
        ]);
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            Importer::NEW => t('neu'),
            Importer::EXISTS => t('schon vorhanden'),
            default => t('nicht übertragbar'),
        };
    }

    /**
     * @param array<string, mixed> $plan
     * @param list<array{category: string, label: string}> $created
     * @return array<string, list<string>>
     */
    private static function itemNotes(array $plan, array $created): array
    {
        $notes = [];
        $byCategory = [];
        foreach ($created as $row) {
            $byCategory[$row['category']] = true;
        }
        foreach ($plan['categories'] as $category => $items) {
            if (!isset($byCategory[$category])) {
                continue;
            }
            foreach ($items as $item) {
                if ($item['notes'] !== [] && $item['status'] === Importer::NEW) {
                    $notes[$item['label']] = $item['notes'];
                }
            }
        }

        return $notes;
    }

    private function deny(User $user): ?Response
    {
        if ($user->role === Role::SystemAdmin) {
            return null;
        }

        return new Response(t('Nur Systemadministratoren dürfen Sicherungen verwalten.'), 403, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }

    private static function uploadLimit(): string
    {
        $limits = array_map(static function (string $value): int {
            $value = trim($value);
            $number = (int) $value;

            return match (strtolower(substr($value, -1))) {
                'g' => $number * 1073741824,
                'm' => $number * 1048576,
                'k' => $number * 1024,
                default => $number,
            };
        }, [(string) ini_get('upload_max_filesize'), (string) ini_get('post_max_size')]);
        $limits = array_filter($limits, static fn (int $v): bool => $v > 0);

        return $limits === [] ? t('unbegrenzt') : format_bytes(min($limits));
    }
}
