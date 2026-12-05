<?php

declare(strict_types=1);

namespace Cenx\Asterisk;

use Cenx\Fax\FaxSettings;

/**
 * Fax empfangen und senden (res_fax mit spandsp). Teil von ConfigGenerator,
 * reine Funktion.
 *
 * Empfang: Eine eingehende Regel (Ziel „Faxbox“) oder die interne Nummer der
 * Box springt nach cenx-faxbox-<id>; dort stehen Absenderkennung und Kopfzeile,
 * cenx-faxin nimmt mit ReceiveFax an. T.38 wird genutzt, wenn der Trunk es
 * anbietet (Trunk-Einstellung), sonst G.711 (Option f: Rückfall auf Audio).
 * Das Fax landet als TIFF im Eingangsverzeichnis, daneben eine Textdatei mit
 * Ergebnis, Seiten und Absender („name=wert|…|end=1“, beim Auflegen in einem
 * Schritt geschrieben); erst dann übernimmt „bin/cenx fax:run“ das Fax (PDF,
 * E-Mail, Webclient). So braucht Asterisk weder Datenbank noch PHP.
 *
 * Versand: „bin/cenx fax:run“ startet je Auftrag per AMI einen Anruf
 *   Local/<auftrag>-<nummer>@cenx-faxdial-<box>   wählt über die ausgehenden Regeln
 *                                                 (Berechtigung, Sperren, Trunks)
 *   cenx-faxout-<box>,<auftrag>                   sendet nach der Annahme mit SendFax
 * Beide Seiten schreiben ihr Ergebnis ins Ausgangsverzeichnis:
 *   job-<auftrag>.txt   answered=1 bei Annahme, beim Auflegen dazu status/error/pages, end=1
 *   dial-<auftrag>.txt  dialstatus (BUSY, NOANSWER, CONGESTION …) beim Auflegen
 */
final class FaxGenerator
{
    public const DEFAULT_SPOOL_DIR = '/var/spool/asterisk/cenx-fax';

    private readonly FaxSettings $fax;

    /**
     * @param array<string, string> $settings
     */
    public function __construct(
        private readonly PbxData $data,
        private readonly array $settings,
    ) {
        $this->fax = FaxSettings::fromSettings($settings);
    }

    public static function inDir(string $spool): string
    {
        return rtrim($spool, '/') . '/in';
    }

    public static function outDir(string $spool): string
    {
        return rtrim($spool, '/') . '/out';
    }

    private function spool(): string
    {
        $path = $this->settings['fax_spool_dir'] ?? self::DEFAULT_SPOOL_DIR;
        if (!preg_match('#^/[A-Za-z0-9_./-]+$#', $path)) {
            throw new \InvalidArgumentException("Ungültiger Pfad: {$path}");
        }

        return rtrim($path, '/');
    }

    /**
     * Zeilen in cenx-local: interne Nummern der Faxboxen (z. B. Faxgerät am ATA).
     */
    public function localLines(): string
    {
        $out = '';
        foreach ($this->data->faxBoxes as $box) {
            if (($box['number'] ?? null) === null || $box['number'] === '') {
                continue;
            }
            $out .= 'exten => ' . ConfigValue::number((string) $box['number'])
                . ',1,Goto(cenx-faxbox-' . (int) $box['id'] . ",s,1)\n";
        }

        return $out;
    }

    public function contexts(): string
    {
        if ($this->data->faxBoxes === []) {
            return '';
        }
        $out = $this->receiveContext() . $this->dialEndContext();
        foreach ($this->data->faxBoxes as $box) {
            $out .= $this->boxContexts($box);
        }

        return $out;
    }

    /**
     * Gemeinsame Optionen für Empfang und Versand.
     *
     * @return list<string>
     */
    private function faxOptions(): array
    {
        return [
            'Set(FAXOPT(ecm)=' . ($this->fax->ecm ? 'yes' : 'no') . ')',
            'Set(FAXOPT(maxrate)=' . $this->fax->maxRate . ')',
            'Set(FAXOPT(minrate)=2400)',
        ];
    }

    /**
     * Absenderkennung und Kopfzeile der Box.
     *
     * @param array<string, mixed> $box
     * @return list<string>
     */
    private static function identity(array $box): array
    {
        $lines = [];
        $station = FaxSettings::stationId((string) ($box['station_id'] ?? ''));
        if ($station !== '') {
            $lines[] = "Set(FAXOPT(localstationid)={$station})";
        }
        $header = FaxSettings::headerText((string) ($box['header'] ?? ''));
        if ($header !== '') {
            $lines[] = "Set(FAXOPT(headerinfo)={$header})";
        }

        return $lines;
    }

    private function receiveContext(): string
    {
        $in = self::inDir($this->spool());
        $out = "[cenx-faxin]\n";
        $out .= "exten => s,1,Set(CENX_FAXBASE={$in}/fax-\${CENX_FAXBOX}-\${FILTER(0123456789.,\${UNIQUEID})})\n";
        $out .= FeatureGenerator::same([
            ...$this->faxOptions(),
            'Answer()',
            // f: ohne T.38 (oder wenn die Aushandlung scheitert) als Audio über G.711
            'ReceiveFax(${CENX_FAXBASE}.tif,f)',
            'Hangup()',
        ]);
        // Eine Zeile „name=wert|…“ in einem Schritt; FILE() ohne Optionen legt die Datei an
        $out .= "exten => h,1,GotoIf(\$[\"\${CENX_FAXBASE}\" = \"\"]?done)\n";
        $out .= FeatureGenerator::same([
            'Set(FILE(${CENX_FAXBASE}.txt)=' . implode('|', [
                'box=${CENX_FAXBOX}',
                ...self::resultFields(),
                'number=${FILTER(0-9+,${CALLERID(num)})}',
                'end=1',
            ]) . ')',
            '(done)NoOp()',
        ]);

        return $out . "\n";
    }

    /**
     * Ergebnis von ReceiveFax/SendFax, gefiltert: kein | und kein Zeilenumbruch im Wert.
     *
     * @return list<string>
     */
    private static function resultFields(): array
    {
        return [
            'status=${FAXSTATUS}',
            'error=${FILTER(A-Za-z0-9_,${FAXERROR})}',
            'pages=${FILTER(0-9,${FAXPAGES})}',
            'bitrate=${FILTER(0-9,${FAXBITRATE})}',
            'station=${FILTER(A-Za-z0-9+,${REMOTESTATIONID})}',
        ];
    }

    private function dialEndContext(): string
    {
        $outDir = self::outDir($this->spool());

        return "[cenx-faxdial-end]\n"
            . "exten => s,1,Set(FILE({$outDir}/dial-\${CENX_FAXJOB}.txt)=dialstatus=\${DIALSTATUS})\n"
            . " same => n,Return()\n\n";
    }

    /**
     * @param array<string, mixed> $box
     */
    private function boxContexts(array $box): string
    {
        $id = (int) $box['id'];
        $name = ConfigValue::text((string) $box['name']);
        $outDir = self::outDir($this->spool());

        // Empfang
        $out = "[cenx-faxbox-{$id}] ; {$name}\n";
        $out .= "exten => s,1,NoOp(Faxbox {$name})\n";
        $out .= FeatureGenerator::same([
            "Set(CENX_FAXBOX={$id})",
            ...self::identity($box),
            'Goto(cenx-faxin,s,1)',
        ]);
        $out .= "\n";

        // Versand, Seite 1: sendet, sobald die Gegenstelle angenommen hat
        $job = "{$outDir}/job-\${CENX_FAXJOB}.txt";
        $out .= "[cenx-faxout-{$id}]\n";
        // Auftragsnummer als Extension; _X! passt auch auf einstellige Nummern
        $out .= "exten => _X!,1,Set(CENX_FAXJOB=\${FILTER(0123456789,\${EXTEN})})\n";
        $out .= FeatureGenerator::same([
            "Set(FILE({$job})=answered=1)",
            ...self::identity($box),
            ...$this->faxOptions(),
            "SendFax({$outDir}/job-\${CENX_FAXJOB}.tif,f)",
            'Hangup()',
        ]);
        $out .= "exten => h,1,GotoIf(\$[\"\${CENX_FAXJOB}\" = \"\"]?done)\n";
        $out .= FeatureGenerator::same([
            "Set(FILE({$job})=" . implode('|', ['answered=1', ...self::resultFields(), 'end=1']) . ')',
            '(done)NoOp()',
        ]);
        $out .= "\n";

        // Versand, Seite 2: wählt wie eine Nebenstelle über die ausgehenden Regeln
        $permission = NumberClass::tryFrom((string) ($box['permission'] ?? '')) ?? NumberClass::National;
        $callerId = (string) ($box['caller_id'] ?? '');
        $callerId = preg_match('/^\+?[0-9]{3,20}$/', $callerId) === 1 ? $callerId : '';
        $out .= "[cenx-faxdial-{$id}]\n";
        $out .= "exten => _X.,1,Set(CENX_FAXJOB=\${FILTER(0123456789,\${CUT(EXTEN,-,1)})})\n";
        $out .= FeatureGenerator::same([
            'Set(CHANNEL(hangup_handler_push)=cenx-faxdial-end,s,1)',
            'Set(CENX_PERM=' . $permission->level() . ')',
            "Set(CENX_OUTBOUND_CID={$callerId})",
            'Set(CENX_EXTENSION=)',
            'Set(CENX_CLIR=0)',
            'Set(CENX_RECORD=0)',
            'Goto(cenx-outbound,${FILTER(0123456789,${CUT(EXTEN,-,2)})},1)',
        ]);

        return $out . "\n";
    }
}
