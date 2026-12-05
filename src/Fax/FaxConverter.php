<?php

declare(strict_types=1);

namespace Cenx\Fax;

/**
 * Wandelt zwischen PDF (Webclient, E-Mail) und TIFF (Asterisk/spandsp).
 */
interface FaxConverter
{
    /**
     * PDF-Dateien (in dieser Reihenfolge) als ein Fax-TIFF auf A4 in Feinauflösung.
     *
     * @param list<string> $pdfs
     * @return int Seiten
     * @throws FaxException
     */
    public function pdfToTiff(array $pdfs, string $tiff): int;

    /**
     * @throws FaxException
     */
    public function tiffToPdf(string $tiff, string $pdf): void;
}
