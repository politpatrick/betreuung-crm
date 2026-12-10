<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Finanzen;

use Espo\Modules\Betreuung\Tools\Zahlungen\Zahlungen;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * „Finanzen auf einen Blick“ an der Person, nur gelesen aus Zahlungen und Vermögen (keine eigenen Felder):
 * Einkommensarten der laufenden Einnahmen (Leistungsart, sonst Kategorie) mit Monatsbetrag, offene Schulden mit
 * Pfändungen und Insolvenz, Konten mit und Girokonten ohne P-Konto.
 */
class Ueberblick
{
    private const PFAENDUNG = ['Kontopfändung', 'Lohn-/Rentenpfändung'];

    public function __construct(
        private EntityManager $entityManager,
        private Zahlungen $zahlungen,
    ) {}

    /**
     * @return array{einkommen: list<array{art: string, monatlich: float}>, einkommenSumme: float,
     *     schulden: array{anzahl: int, summe: float, pfaendungen: list<string>, insolvenz: bool},
     *     pKonto: list<string>, girokontenOhnePKonto: list<string>}
     */
    public function fuer(Entity $person, string $stichtag): array
    {
        $arten = [];

        foreach ($this->zahlungen->laufend($person->getId(), $stichtag)['einnahmen'] as $z) {
            $art = $z['leistungsart'] ?: ($z['kategorie'] ?: 'Sonstige Einkünfte');
            $arten[$art] = round(($arten[$art] ?? 0.0) + $z['monatlich'], 2);
        }

        arsort($arten);
        $einkommen = array_map(fn ($art, $betrag) => ['art' => (string) $art, 'monatlich' => (float) $betrag], array_keys($arten), $arten);

        $schulden = ['anzahl' => 0, 'summe' => 0.0, 'pfaendungen' => [], 'insolvenz' => false];
        $pKonto = $ohne = [];

        foreach ($this->entityManager->getRDBRepository('BetreuungVermoegen')->where(['betreuterId' => $person->getId(),
            'OR' => [['aufgeloestAm' => null], ['aufgeloestAm>' => $stichtag]]])->order('name')->find() as $po) {
            if ($po->get('seite') === 'Verbindlichkeit') {
                $stand = $this->entityManager->getRDBRepository('BetreuungVermoegensstand')
                    ->where(['postenId' => $po->getId(), 'stichtag<=' => $stichtag])->order('stichtag', 'DESC')->findOne();
                $titel = (string) $po->get('titel');
                $schulden['anzahl']++;
                $schulden['summe'] += (float) $stand?->get('betrag');
                in_array($titel, self::PFAENDUNG, true) && !in_array($titel, $schulden['pfaendungen'], true) && $schulden['pfaendungen'][] = $titel;
                $titel === 'Insolvenzverfahren' && $schulden['insolvenz'] = true;
            } elseif ($po->get('pKonto')) {
                $pKonto[] = (string) $po->get('name');
            } elseif ($po->get('art') === 'Girokonto') {
                $ohne[] = (string) $po->get('name');
            }
        }

        $schulden['summe'] = round($schulden['summe'], 2);

        return ['einkommen' => $einkommen, 'einkommenSumme' => round(array_sum($arten), 2), 'schulden' => $schulden,
            'pKonto' => $pKonto, 'girokontenOhnePKonto' => $ohne];
    }
}
