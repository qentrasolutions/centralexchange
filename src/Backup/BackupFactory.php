<?php

declare(strict_types=1);

namespace Cenx\Backup;

use Cenx\Asterisk\AsteriskFactory;
use Cenx\Backup\Target\TargetRepository;
use Cenx\Event\EventLog;
use Cenx\Installer\InstallState;
use Cenx\Security\SecretBox;
use Cenx\Settings\SettingsRepository;
use PDO;

/**
 * Verdrahtet die Backup-Dienste aus config/config.php für Webinterface und bin/cenx.
 */
final class BackupFactory
{
    public readonly BackupPaths $paths;
    public readonly SecretField $secrets;
    public readonly BackupSettings $settings;
    public readonly BackupJobs $jobs;
    public readonly TargetRepository $targets;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        private readonly PDO $pdo,
        private readonly string $root,
    ) {
        $this->paths = BackupPaths::fromConfig($config, $root);
        $this->secrets = new SecretField(new SecretBox((string) ($config['app_key'] ?? '')));
        $this->settings = new BackupSettings(new SettingsRepository($pdo), $this->secrets);
        $this->jobs = new BackupJobs($pdo);
        $this->targets = new TargetRepository($pdo, $this->secrets, $this->paths->tempDir());
    }

    /**
     * @param bool $withAsterisk Asterisk-Dateien nach dem Einspielen neu erzeugen
     */
    public function service(bool $withAsterisk = true): BackupService
    {
        $apply = null;
        if ($withAsterisk && isset($this->config['asterisk'])) {
            $config = $this->config;
            $pdo = $this->pdo;
            $apply = static function () use ($config, $pdo): void {
                AsteriskFactory::configurator($config, $pdo)->apply(true);
            };
        }

        return new BackupService(
            $this->pdo,
            $this->paths,
            $this->settings,
            (string) ($this->config['app_key'] ?? ''),
            $this->root . '/database/migrations',
            $apply,
        );
    }

    /**
     * @param callable(string): void|null $log
     */
    public function worker(?callable $log = null): BackupWorker
    {
        return new BackupWorker(
            $this->service(),
            $this->jobs,
            $this->settings,
            $this->targets,
            new EventLog($this->pdo),
            $this->secrets,
            $this->paths,
            new InstallState($this->paths->varDir),
            $log,
        );
    }
}
