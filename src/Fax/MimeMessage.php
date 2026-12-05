<?php

declare(strict_types=1);

namespace Cenx\Fax;

/**
 * Liest eine E-Mail (RFC 5322/2045) so weit, wie Mail-to-Fax es braucht:
 * Kopfzeilen (mit RFC-2047-Wörtern) und Anhänge aus verschachtelten
 * multipart-Teilen, dekodiert aus Base64 oder quoted-printable.
 */
final class MimeMessage
{
    /** Höchstens so viele Teile, damit eine präparierte Nachricht nicht ausufert */
    private const MAX_PARTS = 200;

    /**
     * @param array<string, string> $headers Kleinbuchstaben => Wert
     * @param list<array{type: string, name: string, data: string}> $parts Blätter
     */
    private function __construct(
        private readonly array $headers,
        private readonly array $parts,
    ) {
    }

    public static function parse(string $raw): self
    {
        [$headers, $body] = self::split($raw);
        $parts = [];
        self::collect($headers, $body, $parts, 0);

        return new self($headers, $parts);
    }

    public function header(string $name): string
    {
        return self::decodeWords($this->headers[strtolower($name)] ?? '');
    }

    /**
     * Anhänge eines Typs oder mit passender Endung.
     *
     * @return list<array{name: string, data: string}>
     */
    public function attachments(string $type, string $extension): array
    {
        $found = [];
        foreach ($this->parts as $part) {
            $name = $part['name'];
            if ($part['type'] === $type || ($name !== '' && str_ends_with(strtolower($name), $extension))) {
                $found[] = ['name' => $name !== '' ? $name : 'dokument' . $extension, 'data' => $part['data']];
            }
        }

        return $found;
    }

    /**
     * @return array{0: array<string, string>, 1: string}
     */
    private static function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $pos = strpos($raw, "\n\n");
        $head = $pos === false ? $raw : substr($raw, 0, $pos);
        $body = $pos === false ? '' : substr($raw, $pos + 2);
        $headers = [];
        $last = null;
        foreach (explode("\n", $head) as $line) {
            if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t") && $last !== null) {
                $headers[$last] .= ' ' . trim($line);
                continue;
            }
            $colon = strpos($line, ':');
            if ($colon === false) {
                continue;
            }
            $last = strtolower(trim(substr($line, 0, $colon)));
            if (!isset($headers[$last])) {
                $headers[$last] = trim(substr($line, $colon + 1));
            } else {
                $last = '_ignored';
                $headers[$last] = '';
            }
        }

        return [$headers, $body];
    }

    /**
     * @param array<string, string> $headers
     * @param list<array{type: string, name: string, data: string}> $parts
     */
    private static function collect(array $headers, string $body, array &$parts, int $depth): void
    {
        if (count($parts) >= self::MAX_PARTS || $depth > 10) {
            return;
        }
        $contentType = $headers['content-type'] ?? 'text/plain';
        $type = strtolower(trim((string) strtok($contentType, ';')));
        if (str_starts_with($type, 'multipart/')) {
            $boundary = self::param($contentType, 'boundary');
            if ($boundary === '') {
                return;
            }
            $chunks = explode("\n--" . $boundary, "\n" . $body);
            array_shift($chunks); // Vorspann
            foreach ($chunks as $chunk) {
                if (str_starts_with($chunk, '--')) {
                    break; // Abschluss
                }
                $chunk = (string) preg_replace('/^[ \t]*\n/', '', $chunk, 1);
                [$partHeaders, $partBody] = self::split($chunk);
                self::collect($partHeaders, $partBody, $parts, $depth + 1);
            }

            return;
        }
        $disposition = $headers['content-disposition'] ?? '';
        $name = self::param($disposition, 'filename');
        if ($name === '') {
            $name = self::param($contentType, 'name');
        }
        $encoding = strtolower(trim($headers['content-transfer-encoding'] ?? ''));
        $data = match ($encoding) {
            'base64' => (string) base64_decode((string) preg_replace('/[^A-Za-z0-9+\/=]/', '', $body), false),
            'quoted-printable' => quoted_printable_decode(str_replace("\n", "\r\n", $body)),
            default => $body,
        };
        $parts[] = [
            'type' => $type,
            'name' => basename(str_replace('\\', '/', self::decodeWords($name))),
            'data' => $data,
        ];
    }

    private static function param(string $header, string $name): string
    {
        // filename*=UTF-8''… (RFC 2231) und filename="…"
        if (preg_match('/;\s*' . preg_quote($name, '/') . '\*=([^\']*)\'[^\']*\'([^;]+)/i', $header, $m) === 1) {
            return rawurldecode(trim($m[2]));
        }
        if (preg_match('/;\s*' . preg_quote($name, '/') . '\s*=\s*("([^"]*)"|[^;\s]+)/i', $header, $m) === 1) {
            return ($m[2] ?? '') !== '' ? $m[2] : trim($m[1], '"');
        }

        return '';
    }

    /**
     * RFC-2047-Wörter (=?UTF-8?B?…?= und =?…?Q?…?=) nach UTF-8.
     */
    public static function decodeWords(string $value): string
    {
        $value = (string) preg_replace('/\?=\s+=\?/', '?==?', $value);

        return (string) preg_replace_callback(
            '/=\?([^?]+)\?([BbQq])\?([^?]*)\?=/',
            static function (array $m): string {
                $text = strtoupper($m[2]) === 'B'
                    ? (string) base64_decode($m[3])
                    : quoted_printable_decode(str_replace('_', ' ', $m[3]));
                $converted = @mb_convert_encoding($text, 'UTF-8', $m[1]);

                return is_string($converted) ? $converted : $text;
            },
            $value,
        );
    }
}
