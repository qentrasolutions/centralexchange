<?php

declare(strict_types=1);

namespace Cenx\Asterisk;

/**
 * Zentrale Anrufbeschränkungen und Sperrliste im Wählplan.
 *
 * Ausgehend prüft cenx-route nach der Berechtigungsstufe der Nebenstelle:
 *   1. gesperrte Einzelnummern (Kontext cenx-blocked-out, alle Schreibweisen),
 *   2. gesperrte Nummernbereiche je Eintrag, außer die Nebenstelle ist davon
 *      ausgenommen. Die Ausnahmen trägt jede Nebenstelle als CENX_EXEMPT mit
 *      (z. B. "-3-7-" = Einträge 3 und 7 gelten für sie nicht).
 * Eingehend prüft cenx-screen die Rufnummer des Anrufers gegen die Bereiche
 * mit Richtung "inbound" oder "both".
 *
 * Notrufe laufen nie über cenx-route und sind deshalb nie betroffen.
 */
final class CallRestrictions
{
    public const DIRECTIONS = ['outbound', 'inbound', 'both'];

    /** @var list<array{id: int, name: string, prefixes: list<string>, direction: string}> */
    private array $restrictions = [];

    /** @var array<int, list<int>> Nebenstellen-ID => Einträge, die für sie nicht gelten */
    private array $exempt = [];

    /**
     * @param list<array<string, mixed>> $restrictions aktive Einträge, mit exempt_extensions
     *        und exempt_groups (Listen von IDs)
     * @param list<array<string, mixed>> $groups Gruppen mit members (Nebenstellen-IDs)
     * @param list<string> $blockedOutbound gesperrte Einzelnummern für ausgehende Anrufe
     */
    public function __construct(
        array $restrictions = [],
        array $groups = [],
        private readonly array $blockedOutbound = [],
    ) {
        $groupMembers = [];
        foreach ($groups as $group) {
            $groupMembers[(int) $group['id']] = array_map('intval', $group['members'] ?? []);
        }
        foreach ($restrictions as $row) {
            $prefixes = self::parsePrefixes((string) ($row['prefixes'] ?? ''));
            if ($prefixes === []) {
                continue;
            }
            $id = (int) $row['id'];
            $direction = in_array($row['direction'] ?? '', self::DIRECTIONS, true)
                ? (string) $row['direction']
                : 'outbound';
            $this->restrictions[] = [
                'id' => $id,
                'name' => (string) ($row['name'] ?? ''),
                'prefixes' => $prefixes,
                'direction' => $direction,
            ];
            $extensions = array_map('intval', $row['exempt_extensions'] ?? []);
            foreach (array_map('intval', $row['exempt_groups'] ?? []) as $groupId) {
                $extensions = array_merge($extensions, $groupMembers[$groupId] ?? []);
            }
            foreach (array_unique($extensions) as $extensionId) {
                $this->exempt[$extensionId][] = $id;
            }
        }
    }

    /**
     * Präfixe aus der Datenbank: nur Ziffern, Doppelte entfernt.
     *
     * @return list<string>
     */
    public static function parsePrefixes(string $prefixes): array
    {
        $list = [];
        foreach (explode(',', $prefixes) as $prefix) {
            $prefix = trim($prefix);
            if (preg_match('/^[0-9]{1,16}$/', $prefix)) {
                $list[] = $prefix;
            }
        }

        return array_values(array_unique($list));
    }

    /**
     * Eingabe aus Formular oder Import in Präfixe ohne Amtsholung umwandeln:
     * Leerzeichen und Trennzeichen weg, +49 wird 0049.
     *
     * @return list<string>
     * @throws \InvalidArgumentException bei ungültigen Präfixen
     */
    public static function normalizePrefixes(string $input): array
    {
        $list = [];
        foreach (preg_split('/[,;\n]+/', $input) ?: [] as $prefix) {
            $prefix = (string) preg_replace('/[\s\/().-]/', '', $prefix);
            if ($prefix === '') {
                continue;
            }
            if (!preg_match('/^\+?[0-9]{1,15}$/', $prefix)) {
                throw new \InvalidArgumentException(t('Ungültiger Präfix: {prefix}', ['prefix' => $prefix]));
            }
            $list[] = str_starts_with($prefix, '+') ? '00' . substr($prefix, 1) : $prefix;
        }

        return array_values(array_unique($list));
    }

    /**
     * Wert für CENX_EXEMPT einer Nebenstelle, leer ohne Ausnahmen.
     */
    public function exemptVar(int $extensionId): string
    {
        $ids = $this->exempt[$extensionId] ?? [];

        return $ids === [] ? '' : '-' . implode('-', $ids) . '-';
    }

    public function hasOutbound(): bool
    {
        return $this->outbound() !== [] || $this->blockedOutbound !== [];
    }

    public function hasInbound(): bool
    {
        return $this->inbound() !== [];
    }

    /**
     * Zeilen für cenx-route (nach der Prüfung der Berechtigungsstufe).
     * Springt zur Marke "restricted", wenn die Nummer gesperrt ist.
     */
    public function routeLines(): string
    {
        $out = '';
        if ($this->blockedOutbound !== []) {
            $out .= " same => n,GotoIf(\$[\${DIALPLAN_EXISTS(cenx-blocked-out,\${EXTEN},1)}]?restricted)"
                . " ; Sperrliste\n";
        }
        foreach ($this->outbound() as $restriction) {
            $id = $restriction['id'];
            $out .= ' same => n,GotoIf($[${REGEX("^(' . implode('|', $restriction['prefixes']) . ')" ${EXTEN})}'
                . " & \${REGEX(\"-{$id}-\" \${CENX_EXEMPT})} = 0]?restricted)"
                . ' ; ' . ConfigValue::text($restriction['name']) . "\n";
        }

        return $out;
    }

    /**
     * Ende von cenx-route: Ansage "nicht erlaubt" statt besetzt.
     */
    public function restrictedLines(): string
    {
        return " same => n(restricted),NoOp(Gesperrte Rufnummer \${EXTEN})\n"
            . " same => n,Answer()\n"
            . " same => n,Playback(ss-noservice)\n"
            . " same => n,Congestion(3)\n";
    }

    /**
     * Zeilen für cenx-screen: Rufnummer des Anrufers in die Schreibweise ohne
     * Amtsholung bringen (+43… und 0043… => 0…, +49… => 0049…) und prüfen.
     */
    public function screenLines(): string
    {
        $prefixes = [];
        foreach ($this->inbound() as $restriction) {
            $prefixes = array_merge($prefixes, $restriction['prefixes']);
        }
        if ($prefixes === []) {
            return '';
        }
        $out = " same => n,Set(CENX_CALLER=\${FILTER(0123456789+,\${CALLERID(num)})})\n";
        $out .= " same => n,ExecIf(\$[\"\${CENX_CALLER:0:1}\" = \"+\"]?Set(CENX_CALLER=00\${CENX_CALLER:1}))\n";
        $out .= " same => n,ExecIf(\$[\"\${CENX_CALLER:0:4}\" = \"0043\"]?Set(CENX_CALLER=0\${CENX_CALLER:4}))\n";
        foreach (array_chunk(array_values(array_unique($prefixes)), 40) as $chunk) {
            $out .= ' same => n,GotoIf(${REGEX("^(' . implode('|', $chunk) . ')" ${CENX_CALLER})}?block)'
                . " ; Beschraenkung eingehend\n";
        }

        return $out;
    }

    /**
     * Kontext mit allen Schreibweisen gesperrter Einzelnummern.
     */
    public function blockedOutContext(): string
    {
        if ($this->blockedOutbound === []) {
            return '';
        }
        $out = "[cenx-blocked-out]\n";
        $seen = [];
        foreach ($this->blockedOutbound as $number) {
            $variants = FeatureGenerator::numberVariants($number);
            foreach ($variants as $variant) {
                // Gewählt wird ohne Amtsholung: 0… im Inland, 00… ins Ausland, ohne +.
                // Ortsnummern ohne Vorwahl bleiben, wie sie eingetragen sind.
                if (isset($seen[$variant]) || !ctype_digit($variant) || (count($variants) > 1 && $variant[0] !== '0')) {
                    continue;
                }
                $seen[$variant] = true;
                $out .= "exten => {$variant},1,Return()\n";
            }
        }

        return $out . "\n";
    }

    /**
     * @return list<array{id: int, name: string, prefixes: list<string>, direction: string}>
     */
    private function outbound(): array
    {
        return array_values(
            array_filter($this->restrictions, static fn (array $r): bool => $r['direction'] !== 'inbound'),
        );
    }

    /**
     * @return list<array{id: int, name: string, prefixes: list<string>, direction: string}>
     */
    private function inbound(): array
    {
        return array_values(
            array_filter($this->restrictions, static fn (array $r): bool => $r['direction'] !== 'outbound'),
        );
    }
}
