<?php

declare(strict_types=1);

namespace Tx9\Backup;

use RuntimeException;

/**
 * Verschlüsselt Backup-Archive mit einer Passphrase, damit Sicherungen in der
 * Cloud oder auf einem NAS ohne Zugriff auf SIP-Passwörter und Schlüssel liegen.
 *
 * Verfahren (libsodium): Schlüssel aus der Passphrase mit Argon2id, Inhalt in
 * Blöcken zu 1 MiB mit XChaCha20-Poly1305 (secretstream). Jeder Block ist
 * authentisiert; ein abgeschnittenes oder verändertes Archiv wird erkannt.
 *
 * Dateiaufbau:
 *   "TX9ENC01" | opslimit (4 Byte) | memlimit (4 Byte) | Salt (16) | Stream-Header (24)
 *   danach je Block: Länge (4 Byte, big endian) | Chiffretext
 * Sicherungen aus der Zeit vor der Umbenennung beginnen mit "CENXENC1"
 * (gleicher Aufbau) und lassen sich weiter entschlüsseln.
 */
final class ArchiveCipher
{
    public const EXTENSION = '.enc';
    private const MAGIC = 'TX9ENC01';
    /** Kennung verschlüsselter Sicherungen vor der Umbenennung (gleich lang wie MAGIC) */
    private const LEGACY_MAGIC = 'CENXENC1';
    private const CHUNK = 1048576;

    public function __construct(
        private readonly int $opsLimit = SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE,
        private readonly int $memLimit = SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE,
    ) {
    }

    public static function isEncrypted(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $magic = fread($handle, strlen(self::MAGIC));
        fclose($handle);

        return $magic === self::MAGIC || $magic === self::LEGACY_MAGIC;
    }

    public function encrypt(string $source, string $target, string $passphrase): void
    {
        if ($passphrase === '') {
            throw new RuntimeException('Leere Passphrase.');
        }
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $key = $this->deriveKey($passphrase, $salt, $this->opsLimit, $this->memLimit);
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        sodium_memzero($key);

        $in = $this->open($source, 'rb');
        $out = $this->open($target, 'wb');
        try {
            fwrite($out, self::MAGIC . pack('NN', $this->opsLimit, $this->memLimit) . $salt . $header);
            $chunk = (string) fread($in, self::CHUNK);
            while (true) {
                $next = feof($in) ? '' : (string) fread($in, self::CHUNK);
                $final = $next === '' && feof($in);
                $tag = $final
                    ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                    : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
                $cipher = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag);
                fwrite($out, pack('N', strlen($cipher)) . $cipher);
                if ($final) {
                    break;
                }
                $chunk = $next;
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    public function decrypt(string $source, string $target, string $passphrase): void
    {
        $in = $this->open($source, 'rb');
        $out = $this->open($target, 'wb');
        try {
            $head = (string) fread($in, strlen(self::MAGIC) + 8 + SODIUM_CRYPTO_PWHASH_SALTBYTES
                + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            if (!str_starts_with($head, self::MAGIC) && !str_starts_with($head, self::LEGACY_MAGIC)) {
                throw new RuntimeException('Die Datei ist kein verschlüsseltes TX9-Backup.');
            }
            $offset = strlen(self::MAGIC);
            ['ops' => $ops, 'mem' => $mem] = (array) unpack('Nops/Nmem', substr($head, $offset, 8));
            $salt = substr($head, $offset + 8, SODIUM_CRYPTO_PWHASH_SALTBYTES);
            $header = substr($head, $offset + 8 + SODIUM_CRYPTO_PWHASH_SALTBYTES);
            if (strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
                throw new RuntimeException('Verschlüsseltes Backup ist beschädigt (Kopf unvollständig).');
            }
            // Grenzen schützen vor manipulierten Köpfen, die Speicher oder Rechenzeit sprengen.
            if ($ops < 1 || $ops > 10 || $mem < 8192 || $mem > 1073741824) {
                throw new RuntimeException('Verschlüsseltes Backup hat ungültige Parameter.');
            }
            $key = $this->deriveKey($passphrase, $salt, (int) $ops, (int) $mem);
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
            sodium_memzero($key);

            $finished = false;
            while (!$finished) {
                $lengthBytes = (string) fread($in, 4);
                if (strlen($lengthBytes) !== 4) {
                    throw new RuntimeException('Verschlüsseltes Backup ist unvollständig (abgeschnitten).');
                }
                $length = (int) unpack('N', $lengthBytes)[1];
                if ($length > self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES) {
                    throw new RuntimeException('Verschlüsseltes Backup ist beschädigt (Blocklänge).');
                }
                $cipher = $length === 0 ? '' : (string) fread($in, $length);
                $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $cipher);
                if ($result === false) {
                    throw new RuntimeException('Passphrase falsch oder Backup beschädigt.');
                }
                [$plain, $tag] = $result;
                fwrite($out, $plain);
                $finished = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            }
            if (fread($in, 1) !== '') {
                throw new RuntimeException('Verschlüsseltes Backup enthält Daten nach dem Ende.');
            }
        } catch (RuntimeException $e) {
            fclose($out);
            @unlink($target);
            throw $e;
        } finally {
            fclose($in);
            if (is_resource($out)) {
                fclose($out);
            }
        }
    }

    private function deriveKey(string $passphrase, string $salt, int $ops, int $mem): string
    {
        return sodium_crypto_pwhash(
            SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES,
            $passphrase,
            $salt,
            $ops,
            $mem,
            SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13,
        );
    }

    /**
     * @return resource
     */
    private function open(string $path, string $mode)
    {
        $handle = @fopen($path, $mode);
        if ($handle === false) {
            throw new RuntimeException("Datei {$path} kann nicht geöffnet werden.");
        }

        return $handle;
    }
}
