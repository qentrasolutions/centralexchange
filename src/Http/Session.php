<?php

declare(strict_types=1);

namespace Cenx\Http;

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

    /**
     * Sperre der Session freigeben, ohne sie zu beenden. Für lang laufende
     * Anfragen (Chat per Long-Polling), damit weitere Anfragen derselben
     * Person nicht warten müssen. Danach sind keine Änderungen mehr möglich.
     */
    public function release(): void;
}
