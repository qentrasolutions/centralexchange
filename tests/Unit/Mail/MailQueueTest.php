<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Mail;

use Cenx\Mail\MailException;
use Cenx\Mail\MailQueue;
use Cenx\Mail\MailTransport;
use PHPUnit\Framework\TestCase;

final class MailQueueTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/cenx-mailq-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testAsteriskMessageGetsOwnSenderAndRecipientsFromHeaders(): void
    {
        // So schreibt app_voicemail: LF-Zeilenenden, eigener From
        $raw = "Date: Thu, 03 Dec 2026 10:00:00 +0100\nFrom: \"Asterisk\" <asterisk@pbx>\n"
            . "To: \"Anna Berger\" <anna@example.at>\nBcc: chef@example.at\nSubject: Neue Sprachnachricht\n"
            . "Message-ID: <x@pbx>\nMIME-Version: 1.0\n\nHallo\n";
        $prepared = MailQueue::prepare($raw, 'pbx@example.at', 'CENX');

        self::assertSame(['anna@example.at', 'chef@example.at'], $prepared['recipients']);
        self::assertStringStartsWith("From: \"CENX\" <pbx@example.at>\r\n", $prepared['message']);
        self::assertStringNotContainsString('asterisk@pbx', $prepared['message']);
        self::assertStringNotContainsString('Bcc:', $prepared['message']);
        self::assertStringEndsWith("\r\n\r\nHallo\r\n", $prepared['message']);
    }

    public function testSendsAndRetriesWithBackoffThenGivesUp(): void
    {
        $queue = new MailQueue($this->dir);
        $queue->enqueue("To: anna@example.at\r\nSubject: eins\r\n\r\nText");
        $transport = new class implements MailTransport {
            public bool $fail = true;
            /** @var list<array{string, list<string>}> */
            public array $sent = [];

            public function send(string $from, array $recipients, string $message): void
            {
                if ($this->fail) {
                    throw new MailException('421 später');
                }
                $this->sent[] = [$from, $recipients];
            }
        };
        $failed = [];
        $onFailed = static function (string $to, string $error) use (&$failed): void {
            $failed[] = "{$to}: {$error}";
        };

        $now = 1_000_000;
        self::assertSame(['sent' => 0, 'deferred' => 1, 'failed' => 0], $queue->flush($transport, 'pbx@example.at', '', $onFailed, $now));
        self::assertSame(1, $queue->status()['queued']);
        self::assertSame('421 später', $queue->status()['last_error']);
        // Vor Ablauf der Wartezeit kein neuer Versuch
        self::assertSame(['sent' => 0, 'deferred' => 0, 'failed' => 0], $queue->flush($transport, 'pbx@example.at', '', $onFailed, $now + 30));

        $transport->fail = false;
        self::assertSame(1, $queue->flush($transport, 'pbx@example.at', '', $onFailed, $now + 61)['sent']);
        self::assertSame([['pbx@example.at', ['anna@example.at']]], $transport->sent);
        self::assertSame(['queued' => 0, 'failed' => 0, 'last_error' => ''], $queue->status());

        // Dauerhaft fehlerhaft: nach MAX_ATTEMPTS nach failed/ und gemeldet
        $transport->fail = true;
        $queue->enqueue("To: ben@example.at\r\nSubject: zwei\r\n\r\nText");
        for ($i = 0; $i < MailQueue::MAX_ATTEMPTS; $i++) {
            $now += 7 * 3600;
            $queue->flush($transport, 'pbx@example.at', '', $onFailed, $now);
        }
        self::assertSame(['ben@example.at: 421 später'], $failed);
        self::assertSame(0, $queue->status()['queued']);
        self::assertSame(1, $queue->status()['failed']);
    }

    public function testPermanentRejectionFailsImmediately(): void
    {
        $queue = new MailQueue($this->dir);
        $queue->enqueue("Subject: ohne Empfänger\r\n\r\nText");
        $transport = new class implements MailTransport {
            public function send(string $from, array $recipients, string $message): void
            {
            }
        };
        $result = $queue->flush($transport, 'pbx@example.at', '');
        self::assertSame(1, $result['failed']);
    }

    public function testSendmailScriptWritesIntoSpool(): void
    {
        $script = dirname(__DIR__, 3) . '/bin/cenx-sendmail';
        $process = proc_open(
            [PHP_BINARY, $script, '-t', '--spool=' . $this->dir],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        fwrite($pipes[0], "To: anna@example.at\nSubject: Test\n\nHallo\n");
        fclose($pipes[0]);
        $stderr = stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), (string) $stderr);

        $files = glob($this->dir . '/*.eml') ?: [];
        self::assertCount(1, $files);
        self::assertSame("To: anna@example.at\nSubject: Test\n\nHallo\n", file_get_contents($files[0]));
    }
}
