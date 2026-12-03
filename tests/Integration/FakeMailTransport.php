<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Mail\MailException;
use Cenx\Mail\MailTransport;

/**
 * Nimmt Nachrichten entgegen, statt sie zu verschicken.
 */
final class FakeMailTransport implements MailTransport
{
    /** @var list<array{string, list<string>, string}> */
    public array $sent = [];
    public string $error = '';

    public function send(string $from, array $recipients, string $message): void
    {
        if ($this->error !== '') {
            throw new MailException('Der SMTP-Server meldet: ' . $this->error);
        }
        $this->sent[] = [$from, $recipients, $message];
    }
}
