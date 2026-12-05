<?php

declare(strict_types=1);

namespace Cenx\Tests\Integration;

use Cenx\Fax\FaxConverter;
use Cenx\Fax\FaxException;
use Cenx\Fax\GhostscriptConverter;

/**
 * Ersatz für Ghostscript/tiff2pdf: prüft nur, ob ein PDF vorliegt, und
 * schreibt Platzhalter. Eine Seite je PDF.
 */
final class FakeFaxConverter implements FaxConverter
{
    /** @var list<string> */
    public array $calls = [];

    public function pdfToTiff(array $pdfs, string $tiff): int
    {
        foreach ($pdfs as $pdf) {
            if (!GhostscriptConverter::isPdf($pdf)) {
                throw new FaxException(t('Die Datei ist kein PDF.'));
            }
        }
        $this->calls[] = 'pdfToTiff:' . count($pdfs);
        file_put_contents($tiff, "II*\0fake");

        return count($pdfs);
    }

    public function tiffToPdf(string $tiff, string $pdf): void
    {
        $this->calls[] = 'tiffToPdf';
        file_put_contents($pdf, "%PDF-1.4\n% fake fax\n");
    }
}
