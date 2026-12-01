<?php

declare(strict_types=1);

namespace Cenx\System;

/**
 * Startet ein Programm ohne Shell (Argumentliste) und sammelt stdout und stderr.
 */
final class Process
{
    /**
     * @param list<string> $command
     * @param array<string, string>|null $env
     */
    public static function run(array $command, int $timeoutSeconds = 120, ?array $env = null): SystemResult
    {
        $pipes = [];
        $spec = [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = @proc_open($command, $spec, $pipes, null, $env);
        if (!is_resource($process)) {
            return new SystemResult(127, 'Konnte ' . $command[0] . ' nicht starten.');
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $output = '';
        $deadline = time() + $timeoutSeconds;
        while (true) {
            $read = [$pipes[1], $pipes[2]];
            $write = $except = null;
            if (@stream_select($read, $write, $except, 1) > 0) {
                foreach ($read as $pipe) {
                    $output .= (string) fread($pipe, 65536);
                }
            }
            $status = proc_get_status($process);
            if (!$status['running']) {
                $output .= stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);

                return new SystemResult((int) $status['exitcode'], $output);
            }
            if (time() > $deadline) {
                proc_terminate($process);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);

                return new SystemResult(124, $output . "\nAbgebrochen nach {$timeoutSeconds} Sekunden.");
            }
        }
    }
}
