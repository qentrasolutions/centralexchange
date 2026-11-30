<?php

declare(strict_types=1);

namespace CentralExchange\Http;

/**
 * Dünne Hülle um die PHP-Session, damit Controller testbar bleiben.
 */
interface Session
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    public function remove(string $key): void;

    /** Neue Session-ID nach Anmeldung (Schutz vor Session Fixation). */
    public function regenerate(): void;

    public function destroy(): void;
}
