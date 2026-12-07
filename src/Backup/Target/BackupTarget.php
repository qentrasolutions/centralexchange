<?php

declare(strict_types=1);

namespace Tx9\Backup\Target;

/**
 * Ein Speicherziel für Sicherungen. Alle Methoden werfen bei Fehlern eine
 * RuntimeException mit einer verständlichen Meldung.
 */
interface BackupTarget
{
    /** Prüft Erreichbarkeit, Zugangsdaten und Schreibrecht, ohne etwas zu hinterlassen. */
    public function test(): void;

    public function upload(string $localFile, string $name): void;

    /**
     * @return list<string> Dateinamen im Ziel (nur Sicherungen von TX9)
     */
    public function list(): array;

    public function delete(string $name): void;
}
