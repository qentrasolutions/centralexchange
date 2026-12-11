<?php

declare(strict_types=1);

namespace Tx9\Webclient;

use Tx9\Auth\Role;
use Tx9\Auth\UserProfile;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

/**
 * Interner Chat im Webclient: Einzelchats zwischen zwei Konten,
 * Gruppenchats mit Namen und feste Gruppenchats, die der Admin anlegt
 * (chat_channels: alle Konten oder eine Abteilung, Mitglieder per syncChannels()).
 *
 * Jede Änderung ist eine Zeile in chat_messages (Text oder Systemhinweis wie
 * „Anna hat Ben hinzugefügt“). Ein Client merkt sich die höchste Nachrichten-ID,
 * die er kennt, und holt mit sync() alles Neuere ab. Gelesen-Stände ändern
 * keine Nachricht; sie stecken in signature(), damit andere Geräte und die
 * Gegenseite (Lesebestätigung) davon erfahren.
 *
 * Jede Methode prüft, dass die Person Mitglied des Gesprächs ist.
 */
final class Chat
{
    public const MAX_LENGTH = 4000;
    public const MAX_TITLE = 100;
    public const PAGE = 50;
    private const SYNC_LIMIT = 500;

    public function __construct(private readonly PDO $pdo)
    {
    }

    // ------------------------------------------------------------- Personen

    /**
     * Alle aktiven Konten außer dem eigenen: mögliche Chatpartner.
     *
     * @return list<array<string, mixed>>
     */
    public function people(int $viewerId): array
    {
        $rows = $this->pdo->query(
            'SELECT u.id, u.username, u.display_name, u.email, u.role, u.first_name, u.last_name, u.company,'
            . ' u.department, u.position, u.location, u.phone_business, u.phone_mobile, u.avatar_hash,'
            . ' (SELECT e.number FROM extensions e WHERE e.user_id = u.id AND e.enabled = 1'
            . ' ORDER BY e.number LIMIT 1) AS extension_number, p.status, p.message'
            . ' FROM users u LEFT JOIN user_presence p ON p.user_id = u.id WHERE u.is_active = 1',
        )->fetchAll();
        $people = [];
        foreach ($rows as $row) {
            if ((int) $row['id'] === $viewerId) {
                continue;
            }
            $profile = UserProfile::fromRow($row);
            $status = PresenceStatus::tryFrom((string) ($row['status'] ?? '')) ?? PresenceStatus::Available;
            $people[] = [
                'id' => $profile->id,
                'name' => $profile->name(),
                'number' => $profile->extension ?? '',
                'department' => $profile->fields['department'],
                'avatar_url' => $profile->avatarUrl('/app/avatar'),
                'status' => $status->value,
                'status_label' => $status->label(),
                'message' => (string) ($row['message'] ?? ''),
            ];
        }
        usort($people, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $people;
    }

    // ------------------------------------------------------------ Gespräche

    /**
     * Einzelchat mit einer anderen Person öffnen; legt ihn beim ersten Mal an.
     */
    public function openDirect(int $userId, int $otherId): int
    {
        if ($otherId === $userId || !$this->isActiveUser($otherId)) {
            throw new InvalidArgumentException(t('Diese Person gibt es nicht.'));
        }
        $key = min($userId, $otherId) . ':' . max($userId, $otherId);
        $stmt = $this->pdo->prepare('SELECT id FROM chat_conversations WHERE direct_key = ?');
        $stmt->execute([$key]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                "INSERT IGNORE INTO chat_conversations (type, direct_key, created_by) VALUES ('direct', ?, ?)",
            )->execute([$key, $userId]);
            $stmt->execute([$key]);
            $id = (int) $stmt->fetchColumn();
            $this->pdo->prepare('INSERT IGNORE INTO chat_members (conversation_id, user_id) VALUES (?, ?), (?, ?)')
                ->execute([$id, $userId, $id, $otherId]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $id;
    }

    /**
     * Gruppenchat anlegen. Die anlegende Person ist immer Mitglied.
     *
     * @param list<int> $memberIds
     */
    public function createGroup(int $userId, string $title, array $memberIds): int
    {
        $title = self::cleanTitle($title);
        $members = $this->activeUsers(array_diff($memberIds, [$userId]));
        if ($members === []) {
            throw new InvalidArgumentException(t('Bitte mindestens eine weitere Person auswählen.'));
        }
        if ($title === '') {
            throw new InvalidArgumentException(t('Bitte einen Namen für die Gruppe eingeben.'));
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("INSERT INTO chat_conversations (type, title, created_by) VALUES ('group', ?, ?)")
                ->execute([$title, $userId]);
            $id = (int) $this->pdo->lastInsertId();
            $insert = $this->pdo->prepare('INSERT INTO chat_members (conversation_id, user_id) VALUES (?, ?)');
            foreach ([$userId, ...$members] as $member) {
                $insert->execute([$id, $member]);
            }
            $this->system($id, $userId, ['event' => 'created', 'title' => $title, 'users' => $members]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        $this->markRead($userId, $id, PHP_INT_MAX);

        return $id;
    }

    public function rename(int $userId, int $conversationId, string $title): void
    {
        $conversation = $this->requireOwnGroup($userId, $conversationId);
        $title = self::cleanTitle($title);
        if ($title === '') {
            throw new InvalidArgumentException(t('Bitte einen Namen für die Gruppe eingeben.'));
        }
        if ($title === $conversation['title']) {
            return;
        }
        $this->pdo->prepare('UPDATE chat_conversations SET title = ? WHERE id = ?')->execute([$title, $conversationId]);
        $this->system($conversationId, $userId, ['event' => 'renamed', 'title' => $title]);
        $this->markRead($userId, $conversationId, PHP_INT_MAX);
    }

    /**
     * @param list<int> $memberIds
     */
    public function addMembers(int $userId, int $conversationId, array $memberIds): void
    {
        $this->requireOwnGroup($userId, $conversationId);
        $current = $this->memberIds($conversationId);
        $new = array_values(array_diff($this->activeUsers($memberIds), $current));
        if ($new === []) {
            return;
        }
        // Neue Mitglieder sehen den Verlauf; als gelesen gilt er erst ab ihrem Beitritt
        $max = $this->lastMessageId($conversationId);
        $insert = $this->pdo->prepare(
            'INSERT INTO chat_members (conversation_id, user_id, last_read_id) VALUES (?, ?, ?)',
        );
        foreach ($new as $member) {
            $insert->execute([$conversationId, $member, $max]);
        }
        $this->system($conversationId, $userId, ['event' => 'added', 'users' => $new]);
        $this->markRead($userId, $conversationId, PHP_INT_MAX);
    }

    public function leave(int $userId, int $conversationId): void
    {
        $this->requireOwnGroup($userId, $conversationId);
        $this->system($conversationId, $userId, ['event' => 'left']);
        $this->pdo->prepare('DELETE FROM chat_members WHERE conversation_id = ? AND user_id = ?')
            ->execute([$conversationId, $userId]);
        // Letzte Person weg: Gruppe mit Verlauf löschen
        if ($this->memberIds($conversationId) === []) {
            $this->pdo->prepare('DELETE FROM chat_conversations WHERE id = ?')->execute([$conversationId]);
        }
    }

    public function setMuted(int $userId, int $conversationId, bool $muted): void
    {
        $this->requireMember($userId, $conversationId);
        $this->pdo->prepare('UPDATE chat_members SET muted = ? WHERE conversation_id = ? AND user_id = ?')
            ->execute([$muted ? 1 : 0, $conversationId, $userId]);
    }

    /**
     * Liste der eigenen Gespräche, neuestes zuerst.
     *
     * @return list<array<string, mixed>>
     */
    public function conversations(int $userId): array
    {
        return $this->summaries($userId, null);
    }

    /**
     * @return array<string, mixed>
     */
    public function conversation(int $userId, int $conversationId): array
    {
        $this->requireMember($userId, $conversationId);

        return $this->summaries($userId, $conversationId)[0];
    }

    // ----------------------------------------------------------- Nachrichten

    /**
     * Verlauf eines Gesprächs, älteste zuerst. Mit $before ältere Seiten nachladen.
     *
     * @return array{messages: list<array<string, mixed>>, has_more: bool}
     */
    public function messages(int $userId, int $conversationId, int $before = 0, int $limit = self::PAGE): array
    {
        $this->requireMember($userId, $conversationId);
        $limit = max(1, min(200, $limit));
        $sql = 'SELECT id, conversation_id, user_id, kind, body, created_at FROM chat_messages'
            . ' WHERE conversation_id = ?';
        $params = [$conversationId];
        if ($before > 0) {
            $sql .= ' AND id < ?';
            $params[] = $before;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $more = count($rows) > $limit;
        $rows = array_reverse(array_slice($rows, 0, $limit));

        return ['messages' => $this->present($rows), 'has_more' => $more];
    }

    /**
     * @return array<string, mixed> die gespeicherte Nachricht
     */
    public function send(int $userId, int $conversationId, string $body): array
    {
        $conversation = $this->requireMember($userId, $conversationId);
        if ($conversation['announce'] && !$this->canAnnounce($userId)) {
            throw new InvalidArgumentException(
                t('In diesem Gruppenchat schreiben nur Administratoren und Teamleitungen.'),
            );
        }
        $body = self::cleanBody($body);
        if ($body === '') {
            throw new InvalidArgumentException(t('Die Nachricht ist leer.'));
        }
        if (mb_strlen($body) > self::MAX_LENGTH) {
            throw new InvalidArgumentException(
                t('Die Nachricht ist zu lang (höchstens {max} Zeichen).', ['max' => self::MAX_LENGTH]),
            );
        }
        $this->pdo->prepare(
            "INSERT INTO chat_messages (conversation_id, user_id, kind, body) VALUES (?, ?, 'text', ?)",
        )->execute([$conversationId, $userId, $body]);
        $id = (int) $this->pdo->lastInsertId();
        $this->markRead($userId, $conversationId, $id);

        $stmt = $this->pdo->prepare(
            'SELECT id, conversation_id, user_id, kind, body, created_at FROM chat_messages WHERE id = ?',
        );
        $stmt->execute([$id]);

        return $this->present($stmt->fetchAll())[0];
    }

    /**
     * Gelesen bis einschließlich $messageId (nie rückwärts).
     */
    public function markRead(int $userId, int $conversationId, int $messageId): void
    {
        $this->requireMember($userId, $conversationId);
        $max = $this->lastMessageId($conversationId);
        $this->pdo->prepare(
            'UPDATE chat_members SET last_read_id = GREATEST(last_read_id, ?)'
            . ' WHERE conversation_id = ? AND user_id = ?',
        )->execute([min($messageId, $max), $conversationId, $userId]);
    }

    public function unreadTotal(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM chat_members cm JOIN chat_messages m ON m.conversation_id = cm.conversation_id"
            . " AND m.id > cm.last_read_id AND m.kind = 'text' AND (m.user_id IS NULL OR m.user_id <> cm.user_id)"
            . ' WHERE cm.user_id = ? AND cm.muted = 0',
        );
        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();
    }

    // ------------------------------------------------------------ Abgleich

    /**
     * Kurzer Fingerabdruck des Zustands, den ein Client kennen muss: höchste
     * Nachrichten-ID seiner Gespräche und die Gelesen-Stände aller Mitglieder.
     * Ändert sich etwas davon, holt der Client neu ab (Long-Polling).
     *
     * @return array{cursor: int, read: string}
     */
    public function signature(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT (SELECT COALESCE(MAX(m.id), 0) FROM chat_messages m JOIN chat_members me'
            . ' ON me.conversation_id = m.conversation_id AND me.user_id = ?) AS cursor_id,'
            . ' COUNT(o.user_id) AS members, COALESCE(SUM(o.last_read_id), 0) AS read_sum,'
            . ' COALESCE(SUM(o.muted), 0) AS muted_sum'
            . ' FROM chat_members me JOIN chat_members o ON o.conversation_id = me.conversation_id'
            . ' WHERE me.user_id = ?',
        );
        $stmt->execute([$userId, $userId]);
        $row = $stmt->fetch();

        return [
            'cursor' => (int) $row['cursor_id'],
            'read' => $row['members'] . '-' . $row['read_sum'] . '-' . $row['muted_sum'],
        ];
    }

    /**
     * Alle Nachrichten nach $since aus den eigenen Gesprächen.
     *
     * @return array{messages: list<array<string, mixed>>, cursor: int, read: string, unread: int}
     */
    public function sync(int $userId, int $since): array
    {
        $signature = $this->signature($userId);
        $messages = [];
        if ($signature['cursor'] > $since) {
            $stmt = $this->pdo->prepare(
                'SELECT m.id, m.conversation_id, m.user_id, m.kind, m.body, m.created_at FROM chat_messages m'
                . ' JOIN chat_members me ON me.conversation_id = m.conversation_id AND me.user_id = ?'
                . ' WHERE m.id > ? ORDER BY m.id LIMIT ' . self::SYNC_LIMIT,
            );
            $stmt->execute([$userId, $since]);
            $messages = $this->present($stmt->fetchAll());
        }

        return [
            'messages' => $messages,
            'cursor' => $signature['cursor'],
            'read' => $signature['read'],
            'unread' => $this->unreadTotal($userId),
        ];
    }

    // ------------------------------------------------- Feste Gruppenchats

    /**
     * Feste Gruppenchats (chat_channels) mit ihren Gesprächen abgleichen:
     * Gespräch anlegen, Namen übernehmen, Mitglieder nach Zielgruppe
     * hinzufügen und entfernen. Läuft beim Speichern im Admin und bei jedem
     * Laden des Chats im Webclient; ohne Änderung nur lesende Abfragen.
     *
     * @param int|null $channelId nur diesen festen Gruppenchat
     * @param int|null $actorId wer im Admin gespeichert hat (Ersteller)
     */
    public function syncChannels(?int $channelId = null, ?int $actorId = null): void
    {
        $sql = 'SELECT ch.id, ch.name, ch.audience, ch.group_id, g.name AS group_name,'
            . ' c.id AS conversation_id, c.title'
            . ' FROM chat_channels ch LEFT JOIN extension_groups g ON g.id = ch.group_id'
            . ' LEFT JOIN chat_conversations c ON c.channel_id = ch.id';
        $params = [];
        if ($channelId !== null) {
            $sql .= ' WHERE ch.id = ?';
            $params[] = $channelId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY ch.id');
        $stmt->execute($params);
        $channels = $stmt->fetchAll();
        if ($channels === []) {
            return;
        }
        // Mehrere Webclients laden gleichzeitig: nur einer gleicht ab, damit
        // Hinweise wie „… gehört jetzt dazu“ nicht doppelt erscheinen
        $lock = $this->pdo->query("SELECT GET_LOCK('tx9_chat_channels', 5)")->fetchColumn();
        try {
            foreach ($channels as $row) {
                if ($lock === 1 || $lock === '1') {
                    // nach dem Warten auf die Sperre den aktuellen Stand lesen
                    $fresh = $this->pdo->prepare('SELECT id, title FROM chat_conversations WHERE channel_id = ?');
                    $fresh->execute([(int) $row['id']]);
                    $conversation = $fresh->fetch();
                    $row['conversation_id'] = $conversation === false ? null : $conversation['id'];
                    $row['title'] = $conversation === false ? null : $conversation['title'];
                }
                $this->syncChannel($row, $actorId);
            }
        } finally {
            if ($lock === 1 || $lock === '1') {
                $this->pdo->query("SELECT RELEASE_LOCK('tx9_chat_channels')");
            }
        }
    }

    /**
     * @param array<string, mixed> $channel
     */
    private function syncChannel(array $channel, ?int $actorId): void
    {
        $target = $this->audience($channel);
        $title = self::cleanTitle((string) $channel['name']);
        $id = $channel['conversation_id'] === null ? null : (int) $channel['conversation_id'];

        if ($id === null) {
            $create = $this->pdo->prepare(
                "INSERT IGNORE INTO chat_conversations (type, title, channel_id, created_by) VALUES ('group', ?, ?, ?)",
            );
            $create->execute([$title, (int) $channel['id'], $actorId]);
            if ($create->rowCount() === 0) {
                return; // gleichzeitig schon angelegt
            }
            $id = (int) $this->pdo->lastInsertId();
            $insert = $this->pdo->prepare('INSERT IGNORE INTO chat_members (conversation_id, user_id) VALUES (?, ?)');
            foreach ($target ?? [] as $member) {
                $insert->execute([$id, $member]);
            }
            $this->system($id, $actorId, ['event' => 'channel_created', 'title' => $title]);

            return;
        }

        if ($title !== (string) $channel['title']) {
            $this->pdo->prepare('UPDATE chat_conversations SET title = ? WHERE id = ?')->execute([$title, $id]);
            $this->system($id, $actorId, ['event' => 'channel_renamed', 'title' => $title]);
        }
        if ($target === null) {
            return; // Abteilung gelöscht: Mitglieder bleiben
        }
        $current = $this->memberIds($id);
        $add = array_values(array_diff($target, $current));
        $remove = array_values(array_diff($current, $target));
        if ($add !== []) {
            $max = $this->lastMessageId($id);
            $insert = $this->pdo->prepare(
                'INSERT IGNORE INTO chat_members (conversation_id, user_id, last_read_id) VALUES (?, ?, ?)',
            );
            $added = [];
            foreach ($add as $member) {
                $insert->execute([$id, $member, $max]);
                if ($insert->rowCount() > 0) {
                    $added[] = $member;
                }
            }
            if ($added !== []) {
                $this->system($id, null, ['event' => 'joined', 'users' => $added]);
            }
        }
        if ($remove !== []) {
            $delete = $this->pdo->prepare('DELETE FROM chat_members WHERE conversation_id = ? AND user_id = ?');
            $removed = [];
            foreach ($remove as $member) {
                $delete->execute([$id, $member]);
                if ($delete->rowCount() > 0) {
                    $removed[] = $member;
                }
            }
            if ($removed !== []) {
                $this->system($id, null, ['event' => 'removed', 'users' => $removed]);
            }
        }
    }

    /**
     * Wer zu einem festen Gruppenchat gehört: alle aktiven Konten oder die
     * Abteilung (Nebenstelle in der Gruppe oder Feld „Abteilung“ gleich dem
     * Gruppennamen, wie der Abteilungsfilter im Team). null = Abteilung gelöscht.
     *
     * @param array<string, mixed> $channel
     * @return list<int>|null
     */
    private function audience(array $channel): ?array
    {
        if ($channel['audience'] === 'all') {
            $ids = $this->pdo->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id')
                ->fetchAll(PDO::FETCH_COLUMN);

            return array_map('intval', $ids);
        }
        if ($channel['group_id'] === null) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT u.id FROM users u WHERE u.is_active = 1 AND (u.id IN ('
            . 'SELECT x.user_id FROM extensions x JOIN extension_group_members gm ON gm.extension_id = x.id'
            . ' WHERE gm.group_id = ? AND x.enabled = 1 AND x.user_id IS NOT NULL)'
            . " OR (TRIM(u.department) <> '' AND TRIM(u.department) = ?)) ORDER BY u.id",
        );
        $stmt->execute([(int) $channel['group_id'], trim((string) $channel['group_name'])]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    // ---------------------------------------------------------------- Hilfen

    /**
     * @return list<array<string, mixed>>
     */
    private function summaries(int $userId, ?int $only): array
    {
        $sql = 'SELECT c.id, c.type, c.title, c.channel_id, ch.description, ch.announce, ch.audience,'
            . ' me.last_read_id, me.muted,'
            . ' (SELECT MAX(m.id) FROM chat_messages m WHERE m.conversation_id = c.id) AS last_id'
            . ' FROM chat_members me JOIN chat_conversations c ON c.id = me.conversation_id'
            . ' LEFT JOIN chat_channels ch ON ch.id = c.channel_id WHERE me.user_id = ?';
        $params = [$userId];
        if ($only !== null) {
            $sql .= ' AND c.id = ?';
            $params[] = $only;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $in = implode(',', $ids);

        // Mitglieder mit Namen und Gelesen-Stand
        $members = [];
        $result = $this->pdo->query(
            'SELECT cm.conversation_id, cm.last_read_id, u.id, u.username, u.display_name, u.email, u.role,'
            . ' u.first_name, u.last_name, u.company, u.department, u.position, u.location, u.phone_business,'
            . ' u.phone_mobile, u.avatar_hash, u.is_active,'
            . ' (SELECT e.number FROM extensions e WHERE e.user_id = u.id AND e.enabled = 1'
            . ' ORDER BY e.number LIMIT 1) AS extension_number'
            . " FROM chat_members cm JOIN users u ON u.id = cm.user_id WHERE cm.conversation_id IN ({$in})",
        );
        foreach ($result->fetchAll() as $row) {
            $profile = UserProfile::fromRow($row);
            $members[(int) $row['conversation_id']][] = [
                'id' => $profile->id,
                'name' => $profile->name(),
                'number' => $profile->extension ?? '',
                'avatar_url' => $profile->avatarUrl('/app/avatar'),
                'active' => (int) $row['is_active'] === 1,
                'read_id' => (int) $row['last_read_id'],
            ];
        }

        // Letzte Nachricht je Gespräch
        $lastIds = array_filter(array_map(static fn (array $r): int => (int) $r['last_id'], $rows));
        $last = [];
        if ($lastIds !== []) {
            $result = $this->pdo->query(
                'SELECT id, conversation_id, user_id, kind, body, created_at FROM chat_messages'
                . ' WHERE id IN (' . implode(',', $lastIds) . ')',
            );
            foreach ($this->present($result->fetchAll()) as $message) {
                $last[$message['conversation_id']] = $message;
            }
        }

        // Ungelesen: Textnachrichten anderer nach dem eigenen Gelesen-Stand
        $stmt = $this->pdo->prepare(
            'SELECT cm.conversation_id, COUNT(m.id) AS unread FROM chat_members cm'
            . ' JOIN chat_messages m ON m.conversation_id = cm.conversation_id AND m.id > cm.last_read_id'
            . " AND m.kind = 'text'"
            . ' AND (m.user_id IS NULL OR m.user_id <> cm.user_id)'
            . " WHERE cm.user_id = ? AND cm.conversation_id IN ({$in}) GROUP BY cm.conversation_id",
        );
        $stmt->execute([$userId]);
        $unread = array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));

        $canAnnounce = $this->canAnnounce($userId);
        $list = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $announce = (int) ($row['announce'] ?? 0) === 1;
            $all = $members[$id] ?? [];
            $others = array_values(array_filter($all, static fn (array $m): bool => $m['id'] !== $userId));
            $peer = $row['type'] === 'direct' ? ($others[0] ?? null) : null;
            $title = $row['type'] === 'direct' ? ($peer['name'] ?? t('Unbekannt')) : (string) $row['title'];
            $list[] = [
                'id' => $id,
                'type' => (string) $row['type'],
                'title' => $title,
                'peer' => $peer === null
                    ? null
                    : ['id' => $peer['id'], 'number' => $peer['number'], 'active' => $peer['active']],
                'avatar_url' => $peer['avatar_url'] ?? null,
                'members' => array_map(
                    static fn (array $m): array => array_diff_key($m, ['read_id' => 1]),
                    $all,
                ),
                // Lesebestätigung: bis wohin haben die anderen gelesen (Einzelchat: die Gegenseite)
                'read_by' => array_map(
                    static fn (array $m): array => ['id' => $m['id'], 'read_id' => $m['read_id']],
                    $others,
                ),
                'last' => $last[$id] ?? null,
                'last_read_id' => (int) $row['last_read_id'],
                'unread' => $unread[$id] ?? 0,
                'muted' => (int) $row['muted'] === 1,
                // Fester Gruppenchat vom Admin: nicht umbenennen, verlassen oder erweitern
                'channel' => $row['channel_id'] === null ? null : [
                    'audience' => (string) $row['audience'],
                    'description' => (string) $row['description'],
                    'announce' => $announce,
                ],
                'can_write' => !$announce || $canAnnounce,
            ];
        }
        usort($list, static fn (array $a, array $b): int => ($b['last']['id'] ?? 0) <=> ($a['last']['id'] ?? 0)
            ?: $b['id'] <=> $a['id']);

        return $list;
    }

    /**
     * Zeilen aus chat_messages für den Client: Zeit als ISO-8601 (UTC),
     * Systemhinweise als fertiger Satz in der Sprache der Person.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function present(array $rows): array
    {
        $names = $this->names($rows);
        $utc = new DateTimeZone('UTC');

        return array_map(function (array $row) use ($names, $utc): array {
            $user = $row['user_id'] === null ? null : (int) $row['user_id'];
            $message = [
                'id' => (int) $row['id'],
                'conversation_id' => (int) $row['conversation_id'],
                'user_id' => $user,
                'sender' => $user === null ? t('Unbekannt') : ($names[$user] ?? t('Unbekannt')),
                'kind' => (string) $row['kind'],
                'text' => (string) $row['body'],
                'time' => (new DateTimeImmutable((string) $row['created_at'], $utc))->format(DATE_ATOM),
            ];
            if ($message['kind'] === 'system') {
                $event = json_decode((string) $row['body'], true);
                $message['event'] = is_array($event) ? (string) ($event['event'] ?? '') : '';
                $message['text'] = self::systemText(is_array($event) ? $event : [], $message['sender'], $names);
            }

            return $message;
        }, $rows);
    }

    /**
     * @param array<string, mixed> $event
     * @param array<int, string> $names
     */
    private static function systemText(array $event, string $by, array $names): string
    {
        $users = implode(', ', array_map(
            static fn ($id): string => $names[(int) $id] ?? t('Unbekannt'),
            is_array($event['users'] ?? null) ? $event['users'] : [],
        ));

        $title = (string) ($event['title'] ?? '');

        return match ($event['event'] ?? '') {
            'created' => t('{name} hat die Gruppe „{title}“ erstellt.', ['name' => $by, 'title' => $title]),
            'renamed' => t('{name} hat die Gruppe in „{title}“ umbenannt.', ['name' => $by, 'title' => $title]),
            'added' => t('{name} hat {users} hinzugefügt.', ['name' => $by, 'users' => $users]),
            'left' => t('{name} hat die Gruppe verlassen.', ['name' => $by]),
            'channel_created' => t('Gruppenchat „{title}“ wurde eingerichtet.', ['title' => $title]),
            'channel_renamed' => t('Der Gruppenchat heißt jetzt „{title}“.', ['title' => $title]),
            'joined' => t('{users} gehört jetzt dazu.', ['users' => $users]),
            'removed' => t('{users} gehört nicht mehr dazu.', ['users' => $users]),
            default => '',
        };
    }

    /**
     * Namen aller Absender und in Systemhinweisen genannten Personen.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<int, string>
     */
    private function names(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if ($row['user_id'] !== null) {
                $ids[(int) $row['user_id']] = true;
            }
            if ($row['kind'] === 'system') {
                $event = json_decode((string) $row['body'], true);
                foreach ((is_array($event) && is_array($event['users'] ?? null)) ? $event['users'] : [] as $id) {
                    $ids[(int) $id] = true;
                }
            }
        }
        if ($ids === []) {
            return [];
        }
        $result = $this->pdo->query(
            'SELECT id, username, display_name, first_name, last_name, role FROM users WHERE id IN ('
            . implode(',', array_keys($ids)) . ')',
        );
        $names = [];
        foreach ($result->fetchAll() as $row) {
            $names[(int) $row['id']] = UserProfile::fromRow($row)->name();
        }

        return $names;
    }

    /**
     * @param array<string, mixed> $event
     */
    private function system(int $conversationId, ?int $userId, array $event): void
    {
        $this->pdo->prepare(
            "INSERT INTO chat_messages (conversation_id, user_id, kind, body) VALUES (?, ?, 'system', ?)",
        )->execute([$conversationId, $userId, json_encode($event, JSON_THROW_ON_ERROR)]);
    }

    /**
     * @return array{type: string, title: string, channel: bool, announce: bool}
     */
    private function requireMember(int $userId, int $conversationId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.type, c.title, c.channel_id, ch.announce FROM chat_conversations c'
            . ' JOIN chat_members me ON me.conversation_id = c.id AND me.user_id = ?'
            . ' LEFT JOIN chat_channels ch ON ch.id = c.channel_id WHERE c.id = ?',
        );
        $stmt->execute([$userId, $conversationId]);
        $row = $stmt->fetch();
        if ($row === false) {
            throw new ChatNotFound(t('Diesen Chat gibt es nicht.'));
        }

        return [
            'type' => (string) $row['type'],
            'title' => (string) $row['title'],
            'channel' => $row['channel_id'] !== null,
            'announce' => (int) ($row['announce'] ?? 0) === 1,
        ];
    }

    /**
     * Gruppe, die Benutzer selbst verwalten (keine feste Gruppe vom Admin).
     *
     * @return array{type: string, title: string, channel: bool, announce: bool}
     */
    private function requireOwnGroup(int $userId, int $conversationId): array
    {
        $conversation = $this->requireMember($userId, $conversationId);
        if ($conversation['type'] !== 'group') {
            throw new InvalidArgumentException(t('Das geht nur in Gruppenchats.'));
        }
        if ($conversation['channel']) {
            throw new InvalidArgumentException(
                t('Diesen Gruppenchat verwaltet die Administration. Mitglieder ergeben sich aus der Abteilung.'),
            );
        }

        return $conversation;
    }

    /**
     * Schreiben in Ankündigungs-Gruppen: alle, die das Admin-Webinterface öffnen dürfen.
     */
    private function canAnnounce(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT role FROM users WHERE id = ? AND is_active = 1');
        $stmt->execute([$userId]);
        $role = Role::tryFrom((string) $stmt->fetchColumn());

        return $role !== null && $role->canAccessAdmin();
    }

    /**
     * @return list<int>
     */
    private function memberIds(int $conversationId): array
    {
        $stmt = $this->pdo->prepare('SELECT user_id FROM chat_members WHERE conversation_id = ?');
        $stmt->execute([$conversationId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private function lastMessageId(int $conversationId): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM chat_messages WHERE conversation_id = ?');
        $stmt->execute([$conversationId]);

        return (int) $stmt->fetchColumn();
    }

    private function isActiveUser(int $id): bool
    {
        return $this->activeUsers([$id]) !== [];
    }

    /**
     * @param array<int> $ids
     * @return list<int> nur die IDs aktiver Konten
     */
    private function activeUsers(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0)));
        if ($ids === []) {
            return [];
        }
        $result = $this->pdo->query(
            'SELECT id FROM users WHERE is_active = 1 AND id IN (' . implode(',', $ids) . ') ORDER BY id',
        );

        return array_map('intval', $result->fetchAll(PDO::FETCH_COLUMN));
    }

    private static function cleanBody(string $body): string
    {
        // Steuerzeichen außer Zeilenumbruch und Tab entfernen, Zeilenenden vereinheitlichen
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $body);

        return trim($body);
    }

    private static function cleanTitle(string $title): string
    {
        $title = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $title));

        return mb_substr($title, 0, self::MAX_TITLE);
    }
}
