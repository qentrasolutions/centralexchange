<?php

declare(strict_types=1);

namespace Cenx\Network\Firewall;

final class Report
{
    public readonly CheckStatus $overall;

    /**
     * @param list<CheckResult> $results
     * @param list<string> $log Ablaufprotokoll für die Anzeige
     */
    public function __construct(
        public readonly array $results,
        public readonly array $log,
    ) {
        $this->overall = Evaluator::overall($results);
    }

    public function count(CheckStatus $status): int
    {
        return count(array_filter($this->results, static fn (CheckResult $r): bool => $r->status === $status));
    }

    public function summary(): string
    {
        return match ($this->overall) {
            CheckStatus::Ok => t('Firewall-Prüfung bestanden: Alles wurde geprüft, nichts ist aufgefallen.'),
            CheckStatus::Error => t('Firewall-Prüfung: {errors} Fehler, {warnings} Warnungen.', [
                'errors' => $this->count(CheckStatus::Error),
                'warnings' => $this->count(CheckStatus::Warning),
            ]),
            CheckStatus::Warning => t('Firewall-Prüfung: keine Fehler, aber {warnings} Warnungen.', [
                'warnings' => $this->count(CheckStatus::Warning),
            ]),
            CheckStatus::Skipped => t('Kein Fehler gefunden, aber {count} Punkte konnten nicht geprüft werden. '
                . 'Das ist kein vollständiger Test.', [
                'count' => $this->count(CheckStatus::Skipped),
            ]),
        };
    }
}
