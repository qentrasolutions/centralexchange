<?php

declare(strict_types=1);

namespace Cenx\Mail;

/**
 * Übergibt eine fertige Nachricht an einen Mailserver.
 */
interface MailTransport
{
    /**
     * @param list<string> $recipients
     * @throws MailException wenn der Server die Nachricht nicht annimmt
     */
    public function send(string $from, array $recipients, string $message): void;
}
