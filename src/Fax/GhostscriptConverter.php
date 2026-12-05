<?php

declare(strict_types=1);

namespace Cenx\Fax;

use Cenx\System\Process;

/**
 * Umwandlung mit Ghostscript (PDF → TIFF G4, 204×196 dpi, A4) und tiff2pdf
 * aus libtiff-tools (TIFF → PDF). Beide ohne Shell aufgerufen, Ghostscript
 * im SAFER-Modus.
 */
final class GhostscriptConverter implements FaxConverter
{
    public function __construct(
        private readonly string $ghostscript = '/usr/bin/gs',
        private readonly string $tiff2pdf = '/usr/bin/tiff2pdf',
    ) {
    }

    public function pdfToTiff(array $pdfs, string $tiff): int
    {
        if ($pdfs === []) {
            throw new FaxException(t('Keine PDF-Datei angegeben.'));
        }
        foreach ($pdfs as $pdf) {
            if (!self::isPdf($pdf)) {
                throw new FaxException(t('Die Datei ist kein PDF.'));
            }
        }
        if (!is_executable($this->ghostscript)) {
            throw new FaxException(t('Ghostscript fehlt auf dem Server (Paket ghostscript).'));
        }
        $result = Process::run([
            $this->ghostscript,
            '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER',
            '-sDEVICE=tiffg4',
            '-r204x196',
            '-sPAPERSIZE=a4', '-dFIXEDMEDIA', '-dPDFFitPage',
            '-sOutputFile=' . $tiff,
            ...$pdfs,
        ], 180);
        if (!$result->ok() || !is_file($tiff) || filesize($tiff) === 0) {
            @unlink($tiff);
            throw new FaxException(t('Das PDF ließ sich nicht in ein Fax umwandeln: {error}', [
                'error' => self::firstLine($result->output),
            ]));
        }
        $pages = TiffInfo::pages($tiff);
        if ($pages < 1) {
            @unlink($tiff);
            throw new FaxException(t('Das PDF hat keine Seiten.'));
        }

        return $pages;
    }

    public function tiffToPdf(string $tiff, string $pdf): void
    {
        if (!is_executable($this->tiff2pdf)) {
            throw new FaxException(t('tiff2pdf fehlt auf dem Server (Paket libtiff-tools).'));
        }
        $result = Process::run([$this->tiff2pdf, '-o', $pdf, '-p', 'A4', $tiff], 120);
        if (!$result->ok() || !is_file($pdf) || filesize($pdf) === 0) {
            @unlink($pdf);
            throw new FaxException(t('Das empfangene Fax ließ sich nicht in ein PDF umwandeln: {error}', [
                'error' => self::firstLine($result->output),
            ]));
        }
    }

    public static function isPdf(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $head = (string) fread($handle, 1024);
        fclose($handle);

        return str_contains($head, '%PDF-');
    }

    private static function firstLine(string $output): string
    {
        $line = trim(strtok(trim($output), "\n") ?: '');

        return $line === '' ? t('unbekannter Fehler') : mb_substr($line, 0, 200);
    }
}
