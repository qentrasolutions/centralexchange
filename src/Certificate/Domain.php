<?php

declare(strict_types=1);

namespace Cenx\Certificate;

use InvalidArgumentException;

/**
 * Öffentlicher Name des Servers, z. B. tel.firma.at. Let's Encrypt stellt nur
 * für echte DNS-Namen aus, nicht für IP-Adressen oder Namen ohne Punkt.
 */
final class Domain
{
    public static function normalize(string $value): string
    {
        $value = strtolower(rtrim(trim($value), '.'));
        $label = '[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?';
        if (
            !preg_match('/^(?=.{4,253}$)(' . $label . '\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$/', $value)
            || filter_var($value, FILTER_VALIDATE_IP) !== false
        ) {
            throw new InvalidArgumentException(
                t('Bitte einen vollständigen Domainnamen eingeben, z. B. tel.firma.at (keine IP-Adresse).'),
            );
        }

        return $value;
    }

    public static function email(string $value): string
    {
        $value = trim($value);
        if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException(t('Die E-Mail-Adresse ist ungültig.'));
        }

        return $value;
    }
}
