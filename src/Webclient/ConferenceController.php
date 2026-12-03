<?php

declare(strict_types=1);

namespace Cenx\Webclient;

use Cenx\Asterisk\ParkConferenceGenerator;
use Cenx\Audit\AuditLogger;
use Cenx\Auth\Role;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Pbx\PbxEngine;
use PDO;
use RuntimeException;

/**
 * Audio-Konferenzräume im Webclient unter /app/api/conferences: alle sehen
 * die Räume und wie viele drin sind; Moderatoren eines Raums (und Telefonie-
 * Admins) sehen die Teilnehmer, schalten stumm, entfernen, sperren und laden
 * ein. Beitreten ist ein normaler Anruf auf die Nummer des Raums.
 */
final class ConferenceController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly PbxEngine $engine,
        private readonly AuditLogger $audit,
    ) {
    }

    public function list(Request $request, User $user): Response
    {
        $ext = $this->extension($user);
        $live = $this->engine->conferences();
        $rooms = [];
        foreach ($this->pdo->query('SELECT * FROM conference_rooms ORDER BY name')->fetchAll() as $row) {
            $id = (int) $row['id'];
            $state = $live[ParkConferenceGenerator::roomName($id)] ?? ['locked' => false, 'participants' => []];
            $moderator = $this->isModerator($user, $ext, $id);
            $rooms[] = [
                'id' => $id,
                'name' => (string) $row['name'],
                'number' => (string) $row['number'],
                'has_pin' => (string) $row['pin'] !== '',
                'moderator' => $moderator,
                'locked' => $state['locked'],
                'count' => count($state['participants']),
                'participants' => $moderator ? $state['participants'] : [],
            ];
        }

        return self::json(['rooms' => $rooms]);
    }

    /**
     * mute, unmute, kick (mit channel), lock, unlock.
     */
    public function action(Request $request, User $user): Response
    {
        $room = $this->room((int) $request->input('room_id'));
        if ($room === null) {
            return self::error(t('Konferenzraum nicht gefunden.'), 404);
        }
        $id = (int) $room['id'];
        if (!$this->isModerator($user, $this->extension($user), $id)) {
            return self::error(t('Nur Moderatoren dürfen die Konferenz steuern.'), 403);
        }
        $action = $request->input('action');
        if (!in_array($action, ['mute', 'unmute', 'kick', 'lock', 'unlock'], true)) {
            return self::error(t('Unbekannte Aktion.'));
        }
        $name = ParkConferenceGenerator::roomName($id);
        $channel = '';
        if (in_array($action, ['mute', 'unmute', 'kick'], true)) {
            $channel = $request->input('channel');
            $present = array_column($this->engine->conferences()[$name]['participants'] ?? [], 'channel');
            if (!in_array($channel, $present, true)) {
                return self::error(t('Der Teilnehmer ist nicht mehr in der Konferenz.'), 404);
            }
        }
        try {
            $this->engine->conferenceAction($name, $action, $channel);
        } catch (RuntimeException $e) {
            return self::error($e->getMessage(), 502);
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'webclient.conference_' . $action,
            'conference_room',
            (string) $id,
            $channel === '' ? [] : ['channel' => $channel],
            $request->clientIp(),
        );

        return self::json(['ok' => true]);
    }

    /**
     * Ruft eine Nummer an und holt sie nach dem Abheben in den Raum. Gewählt
     * wird mit den Rechten der eigenen Nebenstelle (wie eine Umleitung).
     */
    public function invite(Request $request, User $user): Response
    {
        $room = $this->room((int) $request->input('room_id'));
        $ext = $this->extension($user);
        if ($room === null) {
            return self::error(t('Konferenzraum nicht gefunden.'), 404);
        }
        if ($ext === null || !$this->isModerator($user, $ext, (int) $room['id'])) {
            return self::error(t('Nur Moderatoren dürfen die Konferenz steuern.'), 403);
        }
        $number = (string) preg_replace('/[\s\/()-]/', '', $request->input('number'));
        if (preg_match('/^[0-9]{2,32}$/', $number) !== 1) {
            return self::error(t('Ungültige Rufnummer: {number}', ['number' => $number]));
        }
        try {
            $this->engine->originate(
                'Local/' . $number . '@cenx-forward-' . (string) $ext['number'] . '/n',
                'cenx-conf-' . (int) $room['id'],
                'invited',
                sprintf('"%s" <%s>', str_replace('"', '', (string) $room['name']), (string) $room['number']),
            );
        } catch (RuntimeException $e) {
            return self::error(t('Einladen nicht möglich: {reason}', ['reason' => $e->getMessage()]), 502);
        }
        $this->audit->log(
            $user->id,
            $user->username,
            'webclient.conference_invite',
            'conference_room',
            (string) $room['id'],
            ['number' => $number],
            $request->clientIp(),
        );

        return self::json(['ok' => true]);
    }

    /**
     * @param array<string, mixed>|null $ext
     */
    private function isModerator(User $user, ?array $ext, int $roomId): bool
    {
        if (in_array($user->role, [Role::SystemAdmin, Role::TelephonyAdmin], true)) {
            return true;
        }
        if ($ext === null) {
            return false;
        }
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM conference_moderators WHERE room_id = ? AND extension_id = ?',
        );
        $stmt->execute([$roomId, (int) $ext['id']]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function room(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM conference_rooms WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extension(User $user): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM extensions WHERE user_id = ? AND enabled = 1 ORDER BY number LIMIT 1',
        );
        $stmt->execute([$user->id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status)->withHeader('Cache-Control', 'no-store');
    }

    private static function error(string $message, int $status = 422): Response
    {
        return self::json(['error' => $message], $status);
    }
}
