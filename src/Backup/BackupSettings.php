<?php

declare(strict_types=1);

namespace Cenx\Backup;

use Cenx\Settings\SettingsRepository;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Einstellungen der Sicherung aus der Tabelle settings.
 */
final class BackupSettings
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ?SecretField $secrets = null,
    ) {
    }

    public function schedule(?DateTimeZone $timezone = null): Schedule
    {
        $frequency = $this->settings->get('backup_schedule', Schedule::OFF);
        $time = $this->settings->get('backup_time', '02:30');
        $weekday = (int) $this->settings->get('backup_weekday', '7');

        return new Schedule(
            isset(Schedule::LABELS[$frequency]) ? $frequency : Schedule::OFF,
            Schedule::isValidTime($time) ? $time : '02:30',
            isset(Schedule::WEEKDAYS[$weekday]) ? $weekday : 7,
            $timezone ?? Schedule::serverTimezone(),
        );
    }

    public function saveSchedule(Schedule $schedule, DateTimeImmutable $now): void
    {
        $this->settings->set('backup_schedule', $schedule->frequency);
        $this->settings->set('backup_time', $schedule->time);
        $this->settings->set('backup_weekday', (string) $schedule->weekday);
        // Ab jetzt zählen: ein neu eingeschalteter Zeitplan holt keine Sicherung "nach".
        $this->markScheduledRun($now);
    }

    public function lastScheduledRun(): ?DateTimeImmutable
    {
        $value = $this->settings->get('backup_last_scheduled');

        return $value === '' ? null : new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    public function markScheduledRun(DateTimeImmutable $now): void
    {
        $this->settings->set(
            'backup_last_scheduled',
            $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        );
    }

    public function keepLocal(): int
    {
        return max(1, (int) $this->settings->get('backup_keep_local', '7'));
    }

    public function includeVoicemail(): bool
    {
        return $this->settings->get('backup_include_voicemail', '1') === '1';
    }

    public function includeRecordings(): bool
    {
        return $this->settings->get('backup_include_recordings', '1') === '1';
    }

    public function includeCdr(): bool
    {
        return $this->settings->get('backup_include_cdr', '1') === '1';
    }

    public function saveContents(int $keepLocal, bool $voicemail, bool $recordings, bool $cdr): void
    {
        $this->settings->set('backup_keep_local', (string) max(1, min($keepLocal, 365)));
        $this->settings->set('backup_include_voicemail', $voicemail ? '1' : '0');
        $this->settings->set('backup_include_recordings', $recordings ? '1' : '0');
        $this->settings->set('backup_include_cdr', $cdr ? '1' : '0');
    }

    public function hasPassphrase(): bool
    {
        return $this->settings->get('backup_passphrase') !== '';
    }

    public function passphrase(): string
    {
        return $this->secrets?->open($this->settings->get('backup_passphrase')) ?? '';
    }

    public function setPassphrase(string $passphrase): void
    {
        $sealed = $passphrase === '' ? '' : (string) $this->secrets?->seal($passphrase);
        $this->settings->set('backup_passphrase', $sealed);
    }

    public function workerSeenAt(): ?DateTimeImmutable
    {
        $value = $this->settings->get('backup_worker_seen_at');

        return $value === '' ? null : new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    public function markWorkerSeen(DateTimeImmutable $now): void
    {
        $this->settings->set(
            'backup_worker_seen_at',
            $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        );
    }
}
