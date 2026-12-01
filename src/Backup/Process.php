<?php

declare(strict_types=1);

namespace Cenx\Backup;

use RuntimeException;

/**
 * Startet ein Programm ohne Shell (Argumente als Liste, keine Einschleusung
 * über Sonderzeichen möglich) und liefert Exit-Code und Ausgaben.
 */
final class Process
{
    /**
     * @param list<string> $command
     * @return array{code: int, stdout: string, stderr: string}
     */
    public static function run(array $command, ?string $cwd = null): array
    {
        $out = tmpfile();
        $err = tmpfile();
        if ($out === false || $err === false) {
            throw new RuntimeException('Temporäre Dateien für Prozessausgabe nicht verfügbar.');
        }

        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => $out, 2 => $err], $pipes, $cwd);
        if (!is_resource($process)) {
            throw new RuntimeException('Programm konnte nicht gestartet werden: ' . $command[0]);
        }
        $code = proc_close($process);

        rewind($out);
        rewind($err);
        $result = [
            'code' => $code,
            'stdout' => (string) stream_get_contents($out),
            'stderr' => (string) stream_get_contents($err),
        ];
        fclose($out);
        fclose($err);

        return $result;
    }

    /**
     * Wie run(), wirft aber bei einem Exit-Code außerhalb von $okCodes.
     *
     * @param list<string> $command
     * @param list<int> $okCodes
     */
    public static function mustRun(array $command, array $okCodes = [0], ?string $cwd = null): string
    {
        $result = self::run($command, $cwd);
        if (!in_array($result['code'], $okCodes, true)) {
            $detail = trim($result['stderr']) !== '' ? trim($result['stderr']) : trim($result['stdout']);
            throw new RuntimeException(sprintf(
                '%s fehlgeschlagen (Exit-Code %d): %s',
                basename($command[0]),
                $result['code'],
                mb_substr($detail, 0, 500),
            ));
        }

        return $result['stdout'];
    }

    public static function exists(string $program): bool
    {
        if (str_contains($program, '/')) {
            return is_executable($program);
        }
        foreach (explode(':', (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin')) as $dir) {
            if ($dir !== '' && is_executable($dir . '/' . $program)) {
                return true;
            }
        }

        return false;
    }
}
