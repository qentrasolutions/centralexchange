<?php

declare(strict_types=1);

namespace Tx9\Webclient;

use InvalidArgumentException;

/**
 * Das Gespräch gibt es nicht oder die Person ist kein Mitglied (HTTP 404).
 */
final class ChatNotFound extends InvalidArgumentException
{
}
