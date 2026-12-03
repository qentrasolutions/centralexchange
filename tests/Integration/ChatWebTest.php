<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Auth\Role;
use Cenx\Auth\UserRepository;
use Cenx\Dashboard\SystemMetrics;
use Cenx\Http\ArraySession;
use Cenx\Http\Csrf;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Kernel;

/**
 * Interner Chat im Webclient über die echte Kernel-Verdrahtung.
 * Jede Person hat eine eigene Session (eigener Kernel), wie im Browser.
 */
final class ChatWebTest extends DatabaseTestCase
{
    private FakeEngine $engine;
    private string $dir = '';
    /** @var array<string, int> */
    private array $ids = [];
    /** @var array<string, array{0: Kernel, 1: ArraySession}> */
    private array $clients = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("UPDATE settings SET value = 'optional' WHERE name = 'two_factor_mode'");
        $users = new UserRepository($this->pdo());
        $this->ids['anna'] = $users->create('anna', 'anna@example.at', 'Anna Berger', 'geheim-123', Role::User);
        $this->ids['ben'] = $users->create('ben', 'ben@example.at', 'Ben Huber', 'geheim-123', Role::User);
        $this->ids['clara'] = $users->create('clara', 'clara@example.at', 'Clara Wolf', 'geheim-123', Role::Reception);
        $this->ids['dora'] = $users->create('dora', 'dora@example.at', 'Dora Alt', 'geheim-123', Role::User);
        $this->pdo()->exec('UPDATE users SET is_active = 0 WHERE id = ' . $this->ids['dora']);
        $this->pdo()->prepare(
            'INSERT INTO extensions (number, display_name, user_id, sip_username, sip_secret, voicemail_pin)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        )->execute(['101', 'Anna Berger', $this->ids['anna'], '101-abcdef', 'SecretAnna1234567', '1234']);

        $this->dir = sys_get_temp_dir() . '/cenx-chat-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/var', 0777, true);
        $this->engine = new FakeEngine();
        $this->clients = [];
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '') {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    public function testDirectChatDeliversMessagesCountsUnreadAndConfirmsReading(): void
    {
        // Ein Einzelchat je Paar, egal wer ihn öffnet
        $chat = $this->json($this->post('anna', '/app/api/chat/direct', ['user_id' => (string) $this->ids['ben']]))['conversation'];
        self::assertSame('direct', $chat['type']);
        self::assertSame('Ben Huber', $chat['title']);
        $again = $this->json($this->post('ben', '/app/api/chat/direct', ['user_id' => (string) $this->ids['anna']]))['conversation'];
        self::assertSame($chat['id'], $again['id']);
        self::assertSame('Anna Berger', $again['title']);
        self::assertSame('101', $again['peer']['number']);

        $benState = $this->json($this->get('ben', '/app/api/chat'));
        $people = array_column($benState['people'], 'name');
        self::assertContains('Anna Berger', $people);
        self::assertNotContains('Ben Huber', $people, 'sich selbst kann man nicht anschreiben');
        self::assertNotContains('Dora Alt', $people, 'deaktivierte Konten fehlen');

        $sent = $this->json($this->post('anna', '/app/api/chat/send', [
            'conversation_id' => (string) $chat['id'],
            'text' => "  Hallo Ben,\r\nkurze Frage \x07 zum Angebot  ",
        ]))['message'];
        self::assertSame("Hallo Ben,\nkurze Frage  zum Angebot", $sent['text']);
        self::assertSame('Anna Berger', $sent['sender']);

        // Ben bekommt die Nachricht über das Polling, ohne zu warten
        $poll = $this->json($this->get('ben', '/app/api/chat/poll?since=' . $benState['cursor'] . '&read=' . $benState['read'] . '&wait=0'));
        self::assertCount(1, $poll['messages']);
        self::assertSame($sent['id'], $poll['messages'][0]['id']);
        self::assertSame(1, $poll['unread']);
        self::assertSame(1, $this->json($this->get('ben', '/app/api/team'))['counters']['chat']);
        $list = $this->json($this->get('ben', '/app/api/chat'))['conversations'];
        self::assertSame(1, $list[0]['unread']);
        self::assertSame($sent['id'], $list[0]['last']['id']);

        // Anna sieht noch keine Lesebestätigung, nach dem Lesen schon
        $annaList = $this->json($this->get('anna', '/app/api/chat'));
        self::assertSame(0, $annaList['unread'], 'eigene Nachrichten zählen nicht als ungelesen');
        self::assertLessThan($sent['id'], $annaList['conversations'][0]['read_by'][0]['read_id']);
        self::assertSame(0, $this->json($this->post('ben', '/app/api/chat/read', [
            'conversation_id' => (string) $chat['id'],
            'message_id' => (string) $sent['id'],
        ]))['unread']);
        $annaPoll = $this->json($this->get('anna', '/app/api/chat/poll?since=' . $annaList['cursor'] . '&read=' . $annaList['read'] . '&wait=0'));
        self::assertNotSame($annaList['read'], $annaPoll['read'], 'Gelesen-Stand der Gegenseite weckt das Polling');
        self::assertSame($sent['id'], $this->json($this->get('anna', '/app/api/chat'))['conversations'][0]['read_by'][0]['read_id']);

        // Verlauf mit Seiten
        for ($i = 1; $i <= 55; $i++) {
            $this->post('ben', '/app/api/chat/send', ['conversation_id' => (string) $chat['id'], 'text' => "Nr. {$i}"]);
        }
        $page = $this->json($this->get('anna', '/app/api/chat/messages?id=' . $chat['id']));
        self::assertCount(50, $page['messages']);
        self::assertTrue($page['has_more']);
        self::assertSame('Nr. 55', end($page['messages'])['text']);
        $older = $this->json($this->get('anna', '/app/api/chat/messages?id=' . $chat['id'] . '&before=' . $page['messages'][0]['id']));
        self::assertCount(6, $older['messages']);
        self::assertFalse($older['has_more']);
        self::assertSame($sent['id'], $older['messages'][0]['id']);
    }

    public function testOnlyMembersSeeAndWriteInAConversation(): void
    {
        $chat = $this->json($this->post('anna', '/app/api/chat/direct', ['user_id' => (string) $this->ids['ben']]))['conversation'];
        $this->post('anna', '/app/api/chat/send', ['conversation_id' => (string) $chat['id'], 'text' => 'Nur für Ben']);

        self::assertSame(404, $this->get('clara', '/app/api/chat/messages?id=' . $chat['id'])->status);
        self::assertSame(404, $this->post('clara', '/app/api/chat/send', ['conversation_id' => (string) $chat['id'], 'text' => 'Hallo'])->status);
        self::assertSame(404, $this->post('clara', '/app/api/chat/read', ['conversation_id' => (string) $chat['id'], 'message_id' => '1'])->status);
        $clara = $this->json($this->get('clara', '/app/api/chat'));
        self::assertSame([], $clara['conversations']);
        self::assertSame(0, $clara['cursor']);
        self::assertSame([], $this->json($this->get('clara', '/app/api/chat/poll?since=0&wait=0'))['messages']);

        // Ungültiges: leer, zu lang, sich selbst, deaktiviertes Konto, ohne Anmeldung, ohne CSRF
        self::assertSame(422, $this->post('anna', '/app/api/chat/send', ['conversation_id' => (string) $chat['id'], 'text' => " \n "])->status);
        self::assertSame(422, $this->post('anna', '/app/api/chat/send', ['conversation_id' => (string) $chat['id'], 'text' => str_repeat('x', 4001)])->status);
        self::assertSame(422, $this->post('anna', '/app/api/chat/direct', ['user_id' => (string) $this->ids['anna']])->status);
        self::assertSame(422, $this->post('anna', '/app/api/chat/direct', ['user_id' => (string) $this->ids['dora']])->status);
        self::assertSame(422, $this->post('anna', '/app/api/chat/rename', ['conversation_id' => (string) $chat['id'], 'title' => 'X'])->status);
        [$kernel] = $this->client('anna');
        $noCsrf = $kernel->handle(new Request('POST', '/app/api/chat/send', [], ['conversation_id' => (string) $chat['id'], 'text' => 'x']));
        self::assertSame(400, $noCsrf->status);
        $anonymous = (new Kernel($this->config(), $this->pdo(), new ArraySession(), $this->engine, new SystemMetrics()))
            ->handle(new Request('GET', '/app/api/chat'));
        self::assertSame(401, $anonymous->status);
    }

    public function testGroupChatWithMembersRenameAndLeave(): void
    {
        self::assertSame(422, $this->post('anna', '/app/api/chat/group', ['title' => 'Leer', 'members' => ''])->status);
        self::assertSame(422, $this->post('anna', '/app/api/chat/group', [
            'title' => '  ',
            'members' => (string) $this->ids['ben'],
        ])->status);

        $group = $this->json($this->post('anna', '/app/api/chat/group', [
            'title' => 'Vertrieb',
            'members' => $this->ids['ben'] . ',' . $this->ids['dora'] . ',999999',
        ]))['conversation'];
        self::assertSame('group', $group['type']);
        self::assertSame('Vertrieb', $group['title']);
        self::assertEqualsCanonicalizing(['Anna Berger', 'Ben Huber'], array_column($group['members'], 'name'));
        self::assertSame('Anna Berger hat die Gruppe „Vertrieb“ erstellt.', $group['last']['text']);
        self::assertSame(0, $group['unread'], 'Systemhinweise zählen nicht als ungelesen');

        $this->post('ben', '/app/api/chat/send', ['conversation_id' => (string) $group['id'], 'text' => 'Erste Nachricht']);
        $claraBefore = $this->json($this->get('clara', '/app/api/chat'));

        // Clara kommt dazu: sieht den Verlauf, aber nichts davon als ungelesen
        $group = $this->json($this->post('anna', '/app/api/chat/members', [
            'conversation_id' => (string) $group['id'],
            'members' => (string) $this->ids['clara'],
        ]))['conversation'];
        self::assertCount(3, $group['members']);
        self::assertSame('Anna Berger hat Clara Wolf hinzugefügt.', $group['last']['text']);
        $poll = $this->json($this->get('clara', '/app/api/chat/poll?since=' . $claraBefore['cursor'] . '&read=' . $claraBefore['read'] . '&wait=0'));
        self::assertNotSame($claraBefore['cursor'], $poll['cursor']);
        $clara = $this->json($this->get('clara', '/app/api/chat'));
        self::assertSame(0, $clara['conversations'][0]['unread']);
        $history = $this->json($this->get('clara', '/app/api/chat/messages?id=' . $group['id']))['messages'];
        self::assertSame(['system', 'text', 'system'], array_column($history, 'kind'));

        $this->json($this->post('ben', '/app/api/chat/rename', ['conversation_id' => (string) $group['id'], 'title' => 'Vertrieb Ost']));
        $this->post('ben', '/app/api/chat/send', ['conversation_id' => (string) $group['id'], 'text' => 'Neu hier?']);
        $clara = $this->json($this->get('clara', '/app/api/chat'));
        self::assertSame('Vertrieb Ost', $clara['conversations'][0]['title']);
        self::assertSame(1, $clara['unread']);

        // Stumm geschaltet: zählt nicht mehr im Gesamtzähler
        $this->json($this->post('clara', '/app/api/chat/mute', ['conversation_id' => (string) $group['id'], 'muted' => '1']));
        $clara = $this->json($this->get('clara', '/app/api/chat'));
        self::assertTrue($clara['conversations'][0]['muted']);
        self::assertSame(0, $clara['unread']);

        // Verlassen: Ben schreibt nichts mehr hinein, die anderen sehen den Hinweis
        $this->json($this->post('ben', '/app/api/chat/leave', ['conversation_id' => (string) $group['id']]));
        self::assertSame(404, $this->post('ben', '/app/api/chat/send', ['conversation_id' => (string) $group['id'], 'text' => 'x'])->status);
        $last = $this->json($this->get('anna', '/app/api/chat'))['conversations'][0]['last'];
        self::assertSame('Ben Huber hat die Gruppe verlassen.', $last['text']);

        // Letzte Person geht: Gruppe ist weg
        $this->json($this->post('anna', '/app/api/chat/leave', ['conversation_id' => (string) $group['id']]));
        $this->json($this->post('clara', '/app/api/chat/leave', ['conversation_id' => (string) $group['id']]));
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM chat_conversations')->fetchColumn());
    }

    public function testLongPollWaitsAndReleasesTheSession(): void
    {
        $chat = $this->json($this->post('anna', '/app/api/chat/direct', ['user_id' => (string) $this->ids['ben']]))['conversation'];
        $state = $this->json($this->get('ben', '/app/api/chat'));
        [, $session] = $this->client('ben');

        // Nichts Neues: die Anfrage wartet (gekürzt) und kommt leer zurück
        $started = microtime(true);
        $poll = $this->json($this->get('ben', '/app/api/chat/poll?since=' . $state['cursor'] . '&read=' . $state['read'] . '&wait=1'));
        self::assertGreaterThanOrEqual(0.9, microtime(true) - $started);
        self::assertSame([], $poll['messages']);
        self::assertSame(1, $session->released, 'Session wird vor dem Warten freigegeben');

        // Neue Nachricht: sofort zurück
        $this->post('anna', '/app/api/chat/send', ['conversation_id' => (string) $chat['id'], 'text' => 'Bin da']);
        $started = microtime(true);
        $poll = $this->json($this->get('ben', '/app/api/chat/poll?since=' . $state['cursor'] . '&read=' . $state['read'] . '&wait=20'));
        self::assertLessThan(1.0, microtime(true) - $started);
        self::assertSame('Bin da', $poll['messages'][0]['text']);
    }

    public function testSystemMessagesFollowTheReadersLanguage(): void
    {
        $group = $this->json($this->post('anna', '/app/api/chat/group', [
            'title' => 'Team',
            'members' => (string) $this->ids['ben'],
        ]))['conversation'];
        $this->pdo()->exec("INSERT INTO settings (name, value) VALUES ('default_language', 'en')");
        $this->clients = [];
        $last = $this->json($this->get('ben', '/app/api/chat'))['conversations'][0]['last'];
        self::assertSame('Anna Berger created the group “Team”.', $last['text']);
        self::assertSame($group['id'], $last['conversation_id']);
    }

    // ----------------------------------------------------------------- Hilfen

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return [
            'app_key' => self::APP_KEY,
            'var_dir' => $this->dir . '/var',
            'asterisk' => ['config_dir' => $this->dir, 'voicemail_dir' => $this->dir . '/voicemail'],
            'tls_dir' => $this->dir,
        ];
    }

    /**
     * Angemeldeter Kernel je Person.
     *
     * @return array{0: Kernel, 1: ArraySession}
     */
    private function client(string $name): array
    {
        if (!isset($this->clients[$name])) {
            $session = new ArraySession();
            $kernel = new Kernel($this->config(), $this->pdo(), $session, $this->engine, new SystemMetrics());
            $kernel->handle(new Request('GET', '/app/login'));
            $response = $kernel->handle(new Request('POST', '/app/login', [], [
                '_csrf' => (new Csrf($session))->token(),
                'login' => $name,
                'password' => 'geheim-123',
            ]));
            self::assertSame(303, $response->status, $response->body);
            $this->clients[$name] = [$kernel, $session];
        }

        return $this->clients[$name];
    }

    /**
     * @return array<string, mixed>
     */
    private function json(Response $response): array
    {
        self::assertSame(200, $response->status, $response->body);

        return json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string> $data
     */
    private function post(string $name, string $path, array $data): Response
    {
        [$kernel, $session] = $this->client($name);

        return $kernel->handle(new Request('POST', $path, [], $data, [
            'HTTP_HOST' => 'pbx.example.at',
            'HTTP_X_CSRF_TOKEN' => (new Csrf($session))->token(),
        ]));
    }

    private function get(string $name, string $path): Response
    {
        [$kernel] = $this->client($name);
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }

        return $kernel->handle(new Request('GET', $path, $query, [], ['HTTP_HOST' => 'pbx.example.at']));
    }
}
