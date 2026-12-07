<?php

declare(strict_types=1);

namespace Tx9\Tests\Integration;

use Tx9\Mail\MailException;
use Tx9\Mail\MailTransport;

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
