<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Auth\Role;
use Cenx\Auth\UserRepository;
use Cenx\Dashboard\SystemMetrics;
use Cenx\Event\EventLog;
use Cenx\Event\Severity;
use Cenx\Http\ArraySession;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Kernel;
use Cenx\Mail\MailException;
use Cenx\Mail\Mailer;
use Cenx\Mail\MailNotifier;
use Cenx\Mail\MailQueue;
use Cenx\Mail\MailSettings;
use Cenx\Mail\MailTransport;
use Cenx\Security\SecretBox;
use Cenx\Settings\SettingsRepository;
use DateTimeImmutable;

/**
 * Einstellungen > E-Mail mit Testnachricht, Sprachnachrichten in voicemail.conf,
 * Systembenachrichtigungen und verpasste Anrufe.
 */
final class MailWebTest extends DatabaseTestCase
{
    private ArraySession $session;
    private string $dir = '';
    private FakeMailTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $this->pdo()->exec(
            "UPDATE settings SET value = CASE name WHEN 'mail_enabled' THEN '0' WHEN 'mail_port' THEN '587'"
            . " WHEN 'mail_encryption' THEN 'starttls' WHEN 'mail_verify_tls' THEN '1' WHEN 'mail_from_name' THEN 'CENX'"
            . " WHEN 'mail_voicemail' THEN '1' WHEN 'mail_missed_calls' THEN '1' WHEN 'mail_event_level' THEN 'warning'"
            . " ELSE '' END WHERE name LIKE 'mail\\_%'",
        );
        $users = new UserRepository($this->pdo());
        $users->create('admin', 'admin@example.at', 'Sabine Admin', 'geheim-123', Role::SystemAdmin);
        $users->create('tel', 'tel@example.at', 'Tom Telefonie', 'geheim-123', Role::TelephonyAdmin);
        $this->dir = sys_get_temp_dir() . '/cenx-mail-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/asterisk', 0777, true);
        mkdir($this->dir . '/spool');
        $this->session = new ArraySession();
        $this->transport = new FakeMailTransport();
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '') {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
        parent::tearDown();
    }

    public function testSaveSettingsAndSendTestMessage(): void
    {
        $this->pdo()->exec(
            "INSERT INTO extensions (number, display_name, email, sip_username, sip_secret, voicemail_pin)"
            . " VALUES ('100', 'Anna Berger', 'anna@example.at', 'ext100', 'GeheimGeheimGeheim1234', '4711')",
        );
        $this->login('admin');
        $page = $this->get('/settings/mail');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Postausgangsserver (SMTP)', $page->body);
        self::assertStringContainsString('value="admin@example.at"', $page->body, 'Testempfänger = eigene Adresse');

        $response = $this->post('/settings/mail', $this->form(['action' => 'test', 'test_to' => 'it@example.at']));
        self::assertSame(200, $response->status, $response->body);
        self::assertStringContainsString('Testnachricht an it@example.at verschickt', $response->body);
        self::assertCount(1, $this->transport->sent);
        [$from, $to, $message] = $this->transport->sent[0];
        self::assertSame('pbx@example.at', $from);
        self::assertSame(['it@example.at'], $to);
        self::assertStringContainsString('Subject: Testnachricht von Telefonanlage', $message);

        // Passwort verschlüsselt gespeichert, nie im Revisionsprotokoll
        $stored = $this->setting('mail_password');
        self::assertNotSame('', $stored);
        self::assertStringNotContainsString('smtp-geheim', $stored);
        $box = new SecretBox(self::APP_KEY);
        self::assertSame('smtp-geheim', MailSettings::fromSettings(['mail_password' => $stored], $box)->password);
        $audit = (string) $this->pdo()->query("SELECT GROUP_CONCAT(details) FROM audit_log")->fetchColumn();
        self::assertStringNotContainsString('smtp-geheim', $audit);

        // Sprachnachrichten per E-Mail in voicemail.conf
        $voicemail = (string) file_get_contents($this->dir . '/asterisk/voicemail.conf');
        self::assertStringContainsString("[general](+)\nserveremail=pbx@example.at\n", $voicemail);
        self::assertStringContainsString('cenx-sendmail -t --spool=' . $this->dir . '/spool', $voicemail);
        self::assertStringContainsString('100 => 4711,Anna Berger,anna@example.at,,', $voicemail);

        // Leeres Passwortfeld lässt das Passwort stehen; Sprachnachrichten abschalten
        $this->transport->error = '535 5.7.8 Authentication failed';
        $failed = $this->post('/settings/mail', $this->form([
            'password' => '',
            'voicemail' => '',
            'action' => 'test',
            'test_to' => 'it@example.at',
        ]));
        self::assertSame(502, $failed->status);
        self::assertStringContainsString('535 5.7.8 Authentication failed', $failed->body);
        self::assertSame($box->decrypt((string) base64_decode($stored, true)), MailSettings::fromSettings(
            ['mail_password' => $this->setting('mail_password')],
            $box,
        )->password);
        $voicemail = (string) file_get_contents($this->dir . '/asterisk/voicemail.conf');
        self::assertStringNotContainsString('[general]', $voicemail);
        self::assertStringContainsString('100 => 4711,Anna Berger,,,', $voicemail);
    }

    public function testInvalidInputAndPermissions(): void
    {
        $this->login('admin');
        $response = $this->post('/settings/mail', $this->form(['from_address' => 'kaputt']));
        self::assertSame(422, $response->status);
        self::assertStringContainsString('Ungültige Absenderadresse', $response->body);
        self::assertSame('0', $this->setting('mail_enabled'));

        $this->session = new ArraySession();
        $this->login('tel');
        self::assertSame(200, $this->get('/settings/mail')->status);
        self::assertSame(403, $this->post('/settings/mail', $this->form())->status);
    }

    public function testExtensionCanReportMissedCalls(): void
    {
        $this->login('admin');
        $form = $this->get('/extensions/edit');
        self::assertStringContainsString('name="missed_call_email"', $form->body);
    }

    public function testEventsAreMailedToAdministrators(): void
    {
        $this->configure(['mail_admin_recipients' => "it@example.at\nchef@example.at"]);
        $events = new EventLog($this->pdo());
        $events->record(Severity::Error, 'Backup', 'CENX-5002', 'Alt, vor dem ersten Lauf');
        $notifier = $this->notifier();

        // Erster Lauf: keine alte Historie verschicken
        self::assertSame(0, $notifier->mailEvents());
        $events->record(Severity::Info, 'Backup', 'CENX-5001', 'Sicherung erstellt.');
        $events->record(Severity::Error, 'Backup', 'CENX-5002', 'Sicherung fehlgeschlagen: Platte voll');
        $events->record(Severity::Error, Mailer::EVENT_SOURCE, 'CENX-6002', 'E-Mail nicht zustellbar');
        self::assertSame(1, $notifier->mailEvents());
        self::assertSame(0, $notifier->mailEvents(), 'nichts doppelt');

        $mails = $this->spooled();
        self::assertCount(1, $mails);
        self::assertStringContainsString("To: it@example.at, chef@example.at\r\n", $mails[0]);
        self::assertStringContainsString('Sicherung fehlgeschlagen: Platte voll', quoted_printable_decode($mails[0]));
        self::assertStringNotContainsString('Alt, vor dem ersten Lauf', quoted_printable_decode($mails[0]));

        // Und wird verschickt
        $result = $this->mailer()->flush($events);
        self::assertSame(1, $result['sent']);
        self::assertSame(['it@example.at', 'chef@example.at'], $this->transport->sent[0][1]);
    }

    public function testMissedCallsAreMailedOnceAfterTheCallEnded(): void
    {
        $this->configure();
        $this->pdo()->exec(
            "INSERT INTO extensions (number, display_name, email, missed_call_email, sip_username, sip_secret)"
            . " VALUES ('100', 'Anna Berger', 'anna@example.at', 1, 'ext100', 'GeheimGeheimGeheim1234'),"
            . " ('101', 'Ben Huber', 'ben@example.at', 0, 'ext101', 'GeheimGeheimGeheim1234')",
        );
        $cdr = $this->pdo()->prepare(
            'INSERT INTO cdr (calldate, clid, src, dst, channel, dstchannel, duration, billsec, disposition, uniqueid, linkedid)'
            . ' VALUES (NOW() - INTERVAL ? MINUTE, ?, ?, ?, ?, ?, 20, ?, ?, ?, ?)',
        );
        // Verpasst bei Anna und Ben, angenommen bei Anna, gerade erst beendet (noch nicht melden)
        $cdr->execute([10, '"Max Muster" <06641234567>', '06641234567', '100', 'PJSIP/trunk-01', 'PJSIP/ext100-02', 0, 'NO ANSWER', 'a1', 'a1']);
        $cdr->execute([10, '"Max Muster" <06641234567>', '06641234567', '101', 'PJSIP/trunk-03', 'PJSIP/ext101-04', 0, 'NO ANSWER', 'b1', 'b1']);
        $cdr->execute([9, '"Eva" <0111>', '0111', '100', 'PJSIP/trunk-05', 'PJSIP/ext100-06', 15, 'ANSWERED', 'c1', 'c1']);
        $cdr->execute([0, '"Spät" <0222>', '0222', '100', 'PJSIP/trunk-07', 'PJSIP/ext100-08', 0, 'NO ANSWER', 'd1', 'd1']);

        $notifier = $this->notifier();
        self::assertSame(0, $notifier->mailMissedCalls(), 'erster Lauf merkt sich nur den Zeitpunkt');
        $this->pdo()->exec("UPDATE settings SET value = DATE_FORMAT(NOW() - INTERVAL 1 HOUR, '%Y-%m-%d %H:%i:%s') WHERE name = 'mail_missed_until'");
        self::assertSame(1, $notifier->mailMissedCalls());
        self::assertSame(0, $notifier->mailMissedCalls(), 'nichts doppelt');

        $mails = $this->spooled();
        self::assertCount(1, $mails);
        self::assertStringContainsString("To: anna@example.at\r\n", $mails[0]);
        self::assertStringContainsString('Subject: Verpasster Anruf von Max Muster (06641234567)', $mails[0]);
        self::assertStringNotContainsString('0222', $mails[0]);
    }

    public function testExpiringCertificateIsReportedOncePerDay(): void
    {
        $this->configure();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        self::assertNotFalse($key);
        $csr = openssl_csr_new(['commonName' => 'pbx.example.at'], $key);
        self::assertNotFalse($csr);
        $ca = openssl_pkey_new(['private_key_bits' => 2048]);
        $caCsr = openssl_csr_new(['commonName' => 'Test CA'], $ca);
        $caCert = openssl_csr_sign($caCsr, null, $ca, 365);
        $cert = openssl_csr_sign($csr, $caCert, $ca, 10);
        self::assertNotFalse($cert);
        openssl_x509_export($cert, $pem);
        file_put_contents($this->dir . '/fullchain.pem', $pem);

        $notifier = $this->notifier();
        $notifier->checkCertificate(new DateTimeImmutable());
        $notifier->checkCertificate(new DateTimeImmutable());
        $rows = (new EventLog($this->pdo()))->latest();
        self::assertCount(1, $rows);
        self::assertSame('warning', $rows[0]['severity']);
        self::assertMatchesRegularExpression('/läuft in (9|10) Tag\(en\) ab/', (string) $rows[0]['message']);
    }

    /**
     * @param array<string, string> $overrides
     */
    private function configure(array $overrides = []): void
    {
        $settings = new SettingsRepository($this->pdo());
        foreach (
            $overrides + [
                'mail_enabled' => '1',
                'mail_host' => 'smtp.example.at',
                'mail_from' => 'pbx@example.at',
                'mail_from_name' => 'CENX',
            ] as $name => $value
        ) {
            $settings->set($name, $value);
        }
    }

    private function mailer(): Mailer
    {
        $settings = MailSettings::load(new SettingsRepository($this->pdo()), new SecretBox(self::APP_KEY));

        return new Mailer($settings, new MailQueue($this->dir . '/spool'), fn (): MailTransport => $this->transport);
    }

    private function notifier(): MailNotifier
    {
        return new MailNotifier(
            $this->pdo(),
            new SettingsRepository($this->pdo()),
            $this->mailer(),
            new EventLog($this->pdo()),
            $this->dir . '/fullchain.pem',
        );
    }

    /**
     * @return list<string>
     */
    private function spooled(): array
    {
        $files = glob($this->dir . '/spool/*.eml') ?: [];
        sort($files);

        return array_map(static fn (string $f): string => (string) file_get_contents($f), $files);
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'enabled' => '1',
            'host' => 'smtp.example.at',
            'port' => '587',
            'encryption' => 'starttls',
            'verify_tls' => '1',
            'username' => 'pbx@example.at',
            'password' => 'smtp-geheim',
            'from_address' => 'pbx@example.at',
            'from_name' => 'Telefonanlage',
            'voicemail' => '1',
            'missed_calls' => '1',
            'admin_recipients' => 'it@example.at',
            'event_level' => 'warning',
            'action' => 'save',
        ];
    }

    private function kernel(): Kernel
    {
        return new Kernel([
            'app_key' => self::APP_KEY,
            'var_dir' => $this->dir,
            'asterisk' => ['config_dir' => $this->dir . '/asterisk'],
            'tls_dir' => $this->dir,
            'mail_spool_dir' => $this->dir . '/spool',
            'mail_transport' => fn (): MailTransport => $this->transport,
        ], $this->pdo(), $this->session, new FakeEngine(), new SystemMetrics(), system: new FakeSystemRunner());
    }

    private function login(string $login): void
    {
        $this->get('/login');
        $response = $this->kernel()->handle(new Request('POST', '/login', [], [
            '_csrf' => (new Csrf($this->session))->token(),
            'login' => $login,
            'password' => 'geheim-123',
        ]));
        self::assertSame(303, $response->status, $response->body);
    }

    private function setting(string $name): string
    {
        $stmt = $this->pdo()->prepare('SELECT value FROM settings WHERE name = ?');
        $stmt->execute([$name]);

        return (string) $stmt->fetchColumn();
    }

    private function get(string $path): Response
    {
        return $this->kernel()->handle(new Request('GET', $path, [], [], [
            'HTTP_HOST' => 'pbx.example.at',
            'REMOTE_ADDR' => '127.0.0.1',
        ]));
    }

    /**
     * @param array<string, string> $data
     */
    private function post(string $path, array $data): Response
    {
        return $this->kernel()->handle(new Request('POST', $path, [], $data + [
            '_csrf' => (new Csrf($this->session))->token(),
        ], ['HTTP_HOST' => 'pbx.example.at', 'REMOTE_ADDR' => '127.0.0.1']));
    }
}
