<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Email;

use Espo\Core\Utils\Config;
use Espo\Entities\Email;

/**
 * Eingangsweg einer abgerufenen Mail (Plan 30): Fax (Fax-zu-Mail-Dienst) oder eBO (Weiterleitung des eBO-Programms)
 * nach den Absenderregeln unter Administration → Eingangswege (Config betreuungFaxAbsender, betreuungEboAbsender:
 * genaue Adresse oder „@domain“, auch Unterdomains), sonst E-Mail. Daraus wird der Dokumenttyp in paperless.
 */
class Eingangsweg
{
    public const EMAIL = 'E-Mail';
    public const FAX = 'Fax';
    public const EBO = 'eBO';

    public function __construct(private Config $config) {}

    public function fuer(Email $email): string
    {
        if ($email->getStatus() !== Email::STATUS_ARCHIVED) {
            return self::EMAIL;
        }

        return self::art((string) $email->getFromAddress(), (array) ($this->config->get('betreuungFaxAbsender') ?? []),
            (array) ($this->config->get('betreuungEboAbsender') ?? []));
    }

    /**
     * @param list<string> $fax
     * @param list<string> $ebo
     */
    public static function art(string $absender, array $fax, array $ebo): string
    {
        $a = mb_strtolower(trim($absender));

        if ($a === '') {
            return self::EMAIL;
        }

        foreach ([self::FAX => $fax, self::EBO => $ebo] as $art => $regeln) {
            foreach ($regeln as $r) {
                $r = mb_strtolower(trim((string) $r));

                if ($r !== '' && ($r[0] === '@' ? str_ends_with($a, $r) || str_ends_with($a, '.' . substr($r, 1)) : $a === $r)) {
                    return $art;
                }
            }
        }

        return self::EMAIL;
    }

    /** Typ der Anhänge im Posteingang: bei Fax und eBO der Eingangsweg, sonst erkennt paperless den Typ selbst. */
    public static function anhangTyp(string $art): ?string
    {
        return $art === self::EMAIL ? null : $art;
    }
}
