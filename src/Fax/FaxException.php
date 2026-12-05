<?php

declare(strict_types=1);

namespace Cenx\Fax;

use RuntimeException;

/**
 * Fehler beim Umwandeln, Ablegen oder Senden eines Faxes; die Meldung ist für Menschen.
 */
final class FaxException extends RuntimeException
{
}
