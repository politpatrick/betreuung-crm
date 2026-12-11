<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Email;

use Espo\Core\Exceptions\BadRequest;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\ORM\EntityManager;
use Espo\Repositories\PhoneNumber;

/**
 * „Als Fax senden“ (Plan 34) über Mail-zu-Fax des Anbieters: Das Fax geht als E-Mail mit PDF an eine Adresse nach dem
 * Muster aus den Einstellungen (betreuungFaxVersand, z. B. „{nummer}@fax.anbieter.de“). Anbieterneutral; Empfänger sind
 * die aktiven Beteiligten mit einer Telefonnummer der Art „Fax“.
 */
class Fax
{
    public function __construct(
        private EntityManager $entityManager,
        private Beteiligte $beteiligte,
        private Zuordnung $zuordnung,
    ) {}

    /**
     * Adresse für Mail-zu-Fax: {nummer} international ohne „+“ (4930…), {national} mit führender 0 (030…, nur für
     * deutsche Nummern sinnvoll). Nummern ohne Ländervorwahl gelten als deutsch.
     *
     * @throws BadRequest
     */
    public static function adresse(string $muster, string $nummer): string
    {
        $muster = trim($muster);

        if (!str_contains($muster, '@') || (!str_contains($muster, '{nummer}') && !str_contains($muster, '{national}'))) {
            throw new BadRequest('Das Muster für Mail-zu-Fax braucht ein „@“ und {nummer} oder {national}.');
        }

        $ziffern = preg_replace('/\D+/', '', $nummer) ?? '';
        $international = match (true) {
            str_starts_with(trim($nummer), '+') => $ziffern,
            str_starts_with($ziffern, '00') => substr($ziffern, 2),
            str_starts_with($ziffern, '0') => '49' . substr($ziffern, 1),
            default => '',
        };

        if (strlen($international) < 8) {
            throw new BadRequest("„{$nummer}“ ist keine vollständige Faxnummer (mit Vorwahl).");
        }

        $national = str_starts_with($international, '49') ? '0' . substr($international, 2) : '00' . $international;

        return strtr($muster, ['{nummer}' => $international, '{national}' => $national]);
    }

    /**
     * Wie „E-Mail schreiben“, aber mit den Faxnummern der Beteiligten als Mail-zu-Fax-Adressen.
     *
     * @return array{betreff: string, empfaenger: list<array{email: string, name: string, rolle: string, eintrag: string}>}
     * @throws BadRequest
     */
    public function versand(string $personId, string $muster): array
    {
        $betreff = $this->zuordnung->versand($personId)['betreff'];
        /** @var PhoneNumber $nummern */
        $nummern = $this->entityManager->getRepository('PhoneNumber');
        $empfaenger = [];

        foreach ($this->beteiligte->liste($personId) as $b) {
            $e = $b['aktiv'] && in_array($b['typ'], ['Account', 'Contact'], true) ? $this->entityManager->getEntityById($b['typ'], $b['id']) : null;

            foreach ($e ? $nummern->getPhoneNumberData($e) : [] as $n) {
                if ($n->type === 'Fax' && !$n->invalid) {
                    $empfaenger[] = ['email' => self::adresse($muster, (string) $n->phoneNumber), 'name' => $b['name'],
                        'rolle' => trim($b['rolle'] . ' · Fax ' . $n->phoneNumber), 'eintrag' => $b['typ'] . ':' . $b['id']];
                }
            }
        }

        return ['betreff' => $betreff, 'empfaenger' => $empfaenger];
    }
}
