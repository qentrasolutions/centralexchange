<?php

declare(strict_types=1);

namespace Tx9\Webclient;

use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Http\Session;
use InvalidArgumentException;

/**
 * JSON-Schnittstelle des Chats im Webclient unter /app/api/chat.
 *
 * Echtzeit ohne eigenen Dienst: Der Client fragt /app/api/chat/poll mit der
 * höchsten bekannten Nachrichten-ID. Die Anfrage bleibt offen, bis es etwas
 * Neues gibt oder die Wartezeit abläuft (Long-Polling). Die Session wird
 * vorher freigegeben, damit andere Anfragen derselben Person nicht warten.
 */
final class ChatController
{
    /** Längste Wartezeit einer Poll-Anfrage in Sekunden */
    public const MAX_WAIT = 25;
    /** Abstand der Datenbankabfragen während des Wartens in Mikrosekunden */
    private const INTERVAL = 700_000;

    /**
     * @param \Closure(int): void|null $sleep für Tests
     */
    public function __construct(
        private readonly Chat $chat,
        private readonly Session $session,
        private readonly int $maxWait = self::MAX_WAIT,
        private readonly ?\Closure $sleep = null,
    ) {
    }

    /**
     * Gespräche, mögliche Chatpartner und Stand für das Long-Polling.
     */
    public function index(Request $request, User $user): Response
    {
        // Feste Gruppenchats (Alle, Abteilungen) auf den aktuellen Stand bringen
        $this->chat->syncChannels();
        $sync = $this->chat->sync($user->id, 0);

        return self::json([
            'conversations' => $this->chat->conversations($user->id),
            'people' => $this->chat->people($user->id),
            'cursor' => $sync['cursor'],
            'read' => $sync['read'],
            'unread' => $sync['unread'],
        ]);
    }

    public function messages(Request $request, User $user): Response
    {
        return $this->guard(function () use ($request, $user): Response {
            $id = (int) $request->query('id');
            $page = $this->chat->messages($user->id, $id, (int) $request->query('before'));

            return self::json(['conversation' => $this->chat->conversation($user->id, $id)] + $page);
        });
    }

    /**
     * Long-Polling: wartet bis zu ?wait= Sekunden auf neue Nachrichten oder
     * geänderte Gelesen-Stände und liefert dann alles nach ?since=.
     */
    public function poll(Request $request, User $user): Response
    {
        $since = max(0, (int) $request->query('since'));
        $read = $request->query('read');
        $wait = max(0, min($this->maxWait, (int) $request->query('wait')));
        if ($wait > 0) {
            $this->session->release();
            if (function_exists('set_time_limit')) {
                @set_time_limit($wait + 30);
            }
        }
        $deadline = microtime(true) + $wait;
        while (true) {
            $signature = $this->chat->signature($user->id);
            if ($signature['cursor'] !== $since || $signature['read'] !== $read || microtime(true) >= $deadline) {
                break;
            }
            $this->sleep === null ? usleep(self::INTERVAL) : ($this->sleep)(self::INTERVAL);
        }

        return self::json($this->chat->sync($user->id, $since));
    }

    public function send(Request $request, User $user): Response
    {
        return $this->guard(fn (): Response => self::json([
            'message' => $this->chat->send(
                $user->id,
                (int) $request->input('conversation_id'),
                $request->input('text'),
            ),
        ]));
    }

    public function direct(Request $request, User $user): Response
    {
        return $this->guard(function () use ($request, $user): Response {
            $id = $this->chat->openDirect($user->id, (int) $request->input('user_id'));

            return self::json(['conversation' => $this->chat->conversation($user->id, $id)]);
        });
    }

    public function group(Request $request, User $user): Response
    {
        return $this->guard(function () use ($request, $user): Response {
            $id = $this->chat->createGroup($user->id, $request->input('title'), self::ids($request->input('members')));

            return self::json(['conversation' => $this->chat->conversation($user->id, $id)]);
        });
    }

    public function rename(Request $request, User $user): Response
    {
        return $this->guard(function () use ($request, $user): Response {
            $id = (int) $request->input('conversation_id');
            $this->chat->rename($user->id, $id, $request->input('title'));

            return self::json(['conversation' => $this->chat->conversation($user->id, $id)]);
        });
    }

    public function addMembers(Request $request, User $user): Response
    {
        return $this->guard(function () use ($request, $user): Response {
            $id = (int) $request->input('conversation_id');
            $this->chat->addMembers($user->id, $id, self::ids($request->input('members')));

            return self::json(['conversation' => $this->chat->conversation($user->id, $id)]);
        });
    }

    public function leave(Request $request, User $user): Response
    {
        return $this->guard(function () use ($request, $user): Response {
            $this->chat->leave($user->id, (int) $request->input('conversation_id'));

            return self::json(['ok' => true]);
        });
    }

    public function read(Request $request, User $user): Response
    {
        return $this->guard(function () use ($request, $user): Response {
            $this->chat->markRead(
                $user->id,
                (int) $request->input('conversation_id'),
                (int) $request->input('message_id'),
            );

            return self::json(['unread' => $this->chat->unreadTotal($user->id)]);
        });
    }

    public function mute(Request $request, User $user): Response
    {
        return $this->guard(function () use ($request, $user): Response {
            $this->chat->setMuted(
                $user->id,
                (int) $request->input('conversation_id'),
                $request->input('muted') === '1',
            );

            return self::json(['ok' => true]);
        });
    }

    /**
     * @param callable(): Response $action
     */
    private function guard(callable $action): Response
    {
        try {
            return $action();
        } catch (ChatNotFound $e) {
            return self::json(['error' => $e->getMessage()], 404);
        } catch (InvalidArgumentException $e) {
            return self::json(['error' => $e->getMessage()], 422);
        }
    }

    /**
     * „3,7,12“ → [3, 7, 12]
     *
     * @return list<int>
     */
    private static function ids(string $value): array
    {
        return array_values(array_filter(
            array_map('intval', explode(',', $value)),
            static fn (int $id): bool => $id > 0,
        ));
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status)->withHeader('Cache-Control', 'no-store');
    }
}
