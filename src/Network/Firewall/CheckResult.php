<?php

declare(strict_types=1);

namespace Cenx\Network\Firewall;

/**
 * Ergebnis einer einzelnen Prüfung, z. B. „5060/UDP von außen“.
 */
final class CheckResult
{
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly CheckStatus $status,
        public readonly string $detail,
        public readonly string $hint = '',
    ) {
    }
}
