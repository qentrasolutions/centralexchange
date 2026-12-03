<?php

declare(strict_types=1);

namespace Cenx\Mail;

use RuntimeException;

/**
 * Versand fehlgeschlagen. $permanent: Der Server hat endgültig abgelehnt (5xx),
 * ein neuer Versuch ändert nichts.
 */
final class MailException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $permanent = false)
    {
        parent::__construct($message);
    }
}
