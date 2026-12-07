<?php

declare(strict_types=1);

namespace Tx9\Fax;

use RuntimeException;

/**
 * Fehler beim Umwandeln, Ablegen oder Senden eines Faxes; die Meldung ist für Menschen.
 */
final class FaxException extends RuntimeException
{
}
