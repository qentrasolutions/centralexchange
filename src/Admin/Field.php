<?php

declare(strict_types=1);

namespace Cenx\Admin;

/**
 * Ein Formularfeld einer Verwaltungsseite.
 *
 * Typen:
 *   text, email, number, textarea, select, checkbox, secret (leer = unverändert)
 *   destination  Anrufziel (Destination), Spalten <name>_type/_id/_number
 *   members      Nebenstellen mit Reihenfolge, gespeichert vom Modul
 *   custom       eigenes Teil-Template (partial), gespeichert vom Modul
 */
final class Field
{
    /**
     * @param array<string, string>|array<string, array<string, string>> $options für select
     *        (mit Gruppen: Gruppe => [Wert => Text])
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $type = 'text',
        public readonly bool $required = false,
        public readonly array $options = [],
        public readonly string $hint = '',
        public readonly string $default = '',
        public readonly int $min = 0,
        public readonly int $max = 0,
        public readonly string $placeholder = '',
        public readonly string $section = '',
        public readonly string $partial = '',
        public readonly bool $column = true,
        public readonly bool $nullable = false,
    ) {
    }

    /** Wird als Spalte der Haupttabelle gespeichert. */
    public function isColumn(): bool
    {
        return $this->column && !in_array($this->type, ['members', 'custom', 'destination'], true);
    }
}
