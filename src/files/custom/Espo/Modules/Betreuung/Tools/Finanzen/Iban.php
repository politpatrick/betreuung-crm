<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Finanzen;

use Espo\Core\Exceptions\BadRequest;

/**
 * IBAN (Plan 28): einheitlich kompakt gespeichert (DE89370400440532013000), angezeigt in Vierergruppen. Von Hand
 * eingetragene IBANs (Institution, Kontakt, Konto) müssen die Prüfziffer bestehen; im Kontoauszug zählt nur das Format.
 */
class Iban
{
    /** Kompakt in Großbuchstaben, '' wenn es keine IBAN ist (nur Format, ohne Prüfziffer). */
    public static function kompakt(?string $s): string
    {
        $s = strtoupper((string) preg_replace('/[\s\-.]+/', '', (string) $s));

        return preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $s) ? $s : '';
    }

    /** Prüfziffer nach ISO 13616 (mod 97). */
    public static function gueltig(?string $s): bool
    {
        $s = self::kompakt($s);

        if ($s === '') {
            return false;
        }

        $zahl = '';

        foreach (str_split(substr($s, 4) . substr($s, 0, 4)) as $z) {
            $zahl .= ctype_digit($z) ? $z : (string) (ord($z) - 55);
        }

        $rest = 0;

        foreach (str_split($zahl, 7) as $teil) {
            $rest = (int) ($rest . $teil) % 97;
        }

        return $rest === 1;
    }

    public static function anzeige(?string $s): string
    {
        $k = self::kompakt($s);

        return $k === '' ? (string) $s : trim(chunk_split($k, 4, ' '));
    }

    /**
     * Von Hand eingetragene IBANs prüfen und kompakt zurückgeben (leere fallen weg, doppelte auch).
     *
     * @param list<string> $liste
     * @return list<string>
     * @throws BadRequest
     */
    public static function liste(array $liste): array
    {
        $aus = [];

        foreach ($liste as $eintrag) {
            if (trim((string) $eintrag) === '') {
                continue;
            }

            if (!self::gueltig($eintrag)) {
                throw new BadRequest('Ungültige IBAN: ' . self::anzeige(strtoupper(trim((string) $eintrag))) . ' (Prüfziffer oder Format).');
            }

            $aus[] = self::kompakt($eintrag);
        }

        return array_values(array_unique($aus));
    }
}
