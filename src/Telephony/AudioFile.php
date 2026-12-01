<?php

declare(strict_types=1);

namespace Cenx\Telephony;

use InvalidArgumentException;

/**
 * Prüft hochgeladene Ansagen und Wartemusik (F-ACD-01, F-TEL-10). Asterisk
 * spielt WAV mit 16 bit PCM, mono, 8 oder 16 kHz direkt ab. Andere Formate
 * (MP3, Stereo, 44,1 kHz …) wandelt sox um, wenn es installiert ist.
 */
final class AudioFile
{
    public const MAX_BYTES = 15 * 1024 * 1024;

    public function __construct(private readonly string $sox = '/usr/bin/sox')
    {
    }

    /**
     * @return array{audio: string, rate: int, duration_ms: int}
     */
    public function load(string $path, string $originalName): array
    {
        $size = filesize($path);
        if ($size === false || $size === 0) {
            throw new InvalidArgumentException(t('Die Datei ist leer.'));
        }
        if ($size > self::MAX_BYTES) {
            throw new InvalidArgumentException(t('Die Datei ist zu groß (höchstens 15 MB).'));
        }
        $data = (string) file_get_contents($path);
        $info = self::wavInfo($data);
        if (
            $info !== null && $info['format'] === 1 && $info['channels'] === 1 && $info['bits'] === 16
            && in_array($info['rate'], [8000, 16000], true)
        ) {
            return ['audio' => $data, 'rate' => $info['rate'], 'duration_ms' => $info['duration_ms']];
        }

        return $this->convert($path, $originalName);
    }

    /**
     * @return array{audio: string, rate: int, duration_ms: int}
     */
    private function convert(string $path, string $originalName): array
    {
        if (!is_executable($this->sox)) {
            throw new InvalidArgumentException(
                t(
                    'Bitte eine WAV-Datei mit 8 kHz, 16 bit, mono hochladen (zum Umwandeln anderer Formate fehlt sox '
                        . 'auf dem Server).',
                ),
            );
        }
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, ['wav', 'mp3', 'ogg', 'flac', 'aiff', 'au'], true)) {
            throw new InvalidArgumentException(t('Unterstützt werden WAV, MP3, OGG und FLAC.'));
        }
        $target = tempnam(sys_get_temp_dir(), 'cenx-audio') . '.wav';
        $command = [
            $this->sox,
            '-t',
            $extension,
            $path,
            '-r',
            '8000',
            '-c',
            '1',
            '-b',
            '16',
            '-e',
            'signed-integer',
            $target,
        ];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new InvalidArgumentException(t('Die Datei konnte nicht umgewandelt werden.'));
        }
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $data = is_file($target) ? (string) file_get_contents($target) : '';
        @unlink($target);
        $info = self::wavInfo($data);
        if ($code !== 0 || $info === null) {
            throw new InvalidArgumentException(t('Die Datei konnte nicht umgewandelt werden.'));
        }
        if (strlen($data) > self::MAX_BYTES) {
            throw new InvalidArgumentException(t('Die Datei ist zu groß (höchstens 15 MB).'));
        }

        return ['audio' => $data, 'rate' => $info['rate'], 'duration_ms' => $info['duration_ms']];
    }

    /**
     * Liest den Kopf einer RIFF/WAVE-Datei.
     *
     * @return array{format: int, channels: int, rate: int, bits: int, duration_ms: int}|null
     */
    public static function wavInfo(string $data): ?array
    {
        if (strlen($data) < 44 || substr($data, 0, 4) !== 'RIFF' || substr($data, 8, 4) !== 'WAVE') {
            return null;
        }
        $offset = 12;
        $fmt = null;
        $dataSize = null;
        while ($offset + 8 <= strlen($data)) {
            $id = substr($data, $offset, 4);
            $size = unpack('V', substr($data, $offset + 4, 4))[1];
            if ($id === 'fmt ' && $size >= 16) {
                $fmt = unpack('vformat/vchannels/Vrate/Vbyterate/valign/vbits', substr($data, $offset + 8, 16));
            } elseif ($id === 'data') {
                $dataSize = min($size, strlen($data) - $offset - 8);
                break;
            }
            $offset += 8 + $size + ($size % 2);
        }
        if (!is_array($fmt) || $dataSize === null || $fmt['byterate'] <= 0) {
            return null;
        }

        return [
            'format' => (int) $fmt['format'],
            'channels' => (int) $fmt['channels'],
            'rate' => (int) $fmt['rate'],
            'bits' => (int) $fmt['bits'],
            'duration_ms' => (int) round($dataSize / $fmt['byterate'] * 1000),
        ];
    }
}
