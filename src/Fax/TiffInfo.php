<?php

declare(strict_types=1);

namespace Cenx\Fax;

/**
 * Zählt die Seiten (Verzeichnisse, IFD) einer TIFF-Datei, ohne sie zu laden.
 */
final class TiffInfo
{
    public static function pages(string $path): int
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return 0;
        }
        try {
            $header = (string) fread($handle, 8);
            if (strlen($header) !== 8) {
                return 0;
            }
            $order = substr($header, 0, 2);
            if ($order === 'II') {
                [$short, $long] = ['v', 'V'];
            } elseif ($order === 'MM') {
                [$short, $long] = ['n', 'N'];
            } else {
                return 0;
            }
            if (unpack($short, substr($header, 2, 2))[1] !== 42) {
                return 0;
            }
            $offset = unpack($long, substr($header, 4, 4))[1];
            $size = (int) filesize($path);
            $pages = 0;
            $seen = [];
            while ($offset > 0 && $offset < $size && !isset($seen[$offset]) && $pages < 10000) {
                $seen[$offset] = true;
                fseek($handle, $offset);
                $count = (string) fread($handle, 2);
                if (strlen($count) !== 2) {
                    break;
                }
                $entries = unpack($short, $count)[1];
                $pages++;
                fseek($handle, $offset + 2 + $entries * 12);
                $next = (string) fread($handle, 4);
                if (strlen($next) !== 4) {
                    break;
                }
                $offset = unpack($long, $next)[1];
            }

            return $pages;
        } finally {
            fclose($handle);
        }
    }
}
