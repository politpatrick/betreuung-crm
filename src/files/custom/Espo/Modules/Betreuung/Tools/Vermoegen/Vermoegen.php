<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Vermoegen;

use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Konten und Vermögenswerte (Glossar: Vermögensposten, Stand): Vermögen zum Stichtag – je Posten, der an dem Tag
 * besteht (eröffnet bis dahin, nicht vorher aufgelöst), der letzte Stand bis zum Stichtag; Summen für Vermögen und
 * Verbindlichkeiten, Reinvermögen. Posten ohne Stand zählen mit 0 und werden gezählt (Lücke im Verzeichnis).
 */
class Vermoegen
{
    public function __construct(private EntityManager $entityManager) {}

    /**
     * @return array{vermoegen: list<array<string, mixed>>, verbindlichkeiten: list<array<string, mixed>>,
     *     summeVermoegen: float, summeVerbindlichkeiten: float, rein: float, ohneStand: int}
     */
    public function stand(string $personId, string $stichtag): array
    {
        $liste = ['Vermögen' => [], 'Verbindlichkeit' => []];
        $posten = $this->entityManager->getRDBRepository('BetreuungVermoegen')
            ->where(['betreuterId' => $personId,
                'OR' => [['eroeffnetAm' => null], ['eroeffnetAm<=' => $stichtag]],
                'AND' => [['OR' => [['aufgeloestAm' => null], ['aufgeloestAm>' => $stichtag]]]]])
            ->order('name')
            ->find();

        foreach ($posten as $po) {
            $liste[$po->get('seite') === 'Verbindlichkeit' ? 'Verbindlichkeit' : 'Vermögen'][] = $this->zeile($po, $stichtag);
        }

        $summe = fn (array $zeilen) => round(array_sum(array_map(fn ($z) => $z['betrag'] ?? 0.0, $zeilen)), 2);
        $verm = $summe($liste['Vermögen']);
        $verb = $summe($liste['Verbindlichkeit']);
        $ohne = count(array_filter([...$liste['Vermögen'], ...$liste['Verbindlichkeit']], fn ($z) => $z['betrag'] === null));

        return ['vermoegen' => $liste['Vermögen'], 'verbindlichkeiten' => $liste['Verbindlichkeit'], 'summeVermoegen' => $verm,
            'summeVerbindlichkeiten' => $verb, 'rein' => round($verm - $verb, 2), 'ohneStand' => $ohne];
    }

    /** Vor dem Speichern eines Postens: Zuständigkeit von der Person. */
    public function vorbereitenPosten(Entity $po): void
    {
        $person = $po->isNew() && $po->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $po->get('betreuterId')) : null;

        if ($person) {
            $po->get('assignedUserId') || $po->set('assignedUserId', $person->get('assignedUserId'));
            $po->getLinkMultipleIdList('teams') || $po->set('teamsIds', $person->getLinkMultipleIdList('teams'));
        }
    }

    /** Vor dem Speichern eines Stands: Name „Posten · Datum“, Person und Zuständigkeit vom Posten. */
    public function vorbereitenStand(Entity $s): void
    {
        $po = $s->get('postenId') ? $this->entityManager->getEntityById('BetreuungVermoegen', $s->get('postenId')) : null;

        if (!$po) {
            return;
        }

        $s->set('name', $po->get('name') . ($s->get('stichtag') ? ' · ' . date('d.m.Y', strtotime($s->get('stichtag'))) : ''));
        $s->set('betreuterId', $po->get('betreuterId'));

        if ($s->isNew()) {
            $s->get('assignedUserId') || $s->set('assignedUserId', $po->get('assignedUserId'));
            $s->getLinkMultipleIdList('teams') || $s->set('teamsIds', $po->getLinkMultipleIdList('teams'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function zeile(Entity $po, string $stichtag): array
    {
        $stand = $this->entityManager->getRDBRepository('BetreuungVermoegensstand')
            ->where(['postenId' => $po->getId(), 'stichtag<=' => $stichtag])
            ->order('stichtag', 'DESC')
            ->order('createdAt', 'DESC')
            ->findOne();
        $institut = $po->get('institutId') ? $this->entityManager->getEntityById('Account', $po->get('institutId')) : null;
        $nachweis = $stand?->get('nachweisId') ? $this->entityManager->getEntityById('Document', $stand->get('nachweisId')) : null;

        return [
            'id' => $po->getId(),
            'bezeichnung' => (string) $po->get('name'),
            'art' => (string) $po->get('art'),
            'institut' => (string) $institut?->get('name'),
            'nummer' => (string) $po->get('nummer'),
            'betrag' => $stand ? round((float) $stand->get('betrag'), 2) : null,
            'standVom' => $stand?->get('stichtag'),
            'nachweis' => (string) $nachweis?->get('name'),
        ];
    }
}
