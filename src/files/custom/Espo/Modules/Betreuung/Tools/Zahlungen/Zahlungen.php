<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Zahlungen;

use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Regelmäßige Zahlungen (Glossar): laufende Einnahmen und Ausgaben zum Stichtag mit Monatsbetrag (Turnus umgerechnet),
 * Summen und Überschuss/Fehlbetrag; Folgezahlung beendet die vorherige am Vortag; befristete Leistungen mit
 * „Weiterbewilligung beantragen“ bekommen eine Aufgabe sechs Wochen vor dem Ende.
 */
class Zahlungen
{
    public const TEILER = ['monatlich' => 1, 'vierteljährlich' => 3, 'halbjährlich' => 6, 'jährlich' => 12];
    public const VORLAUF_WOCHEN = 6;
    private const ERLEDIGT = ['Completed', 'Canceled'];

    public function __construct(private EntityManager $entityManager) {}

    /**
     * @return array{einnahmen: list<array<string, mixed>>, ausgaben: list<array<string, mixed>>,
     *     summeEinnahmen: float, summeAusgaben: float, saldo: float}
     */
    public function laufend(string $personId, string $stichtag): array
    {
        $liste = ['Einnahme' => [], 'Ausgabe' => []];
        $zahlungen = $this->entityManager->getRDBRepository('BetreuungZahlung')
            ->where(['betreuterId' => $personId, 'beginn<=' => $stichtag,
                'OR' => [['ende' => null], ['ende>=' => $stichtag]]])
            ->order('name')
            ->find();

        foreach ($zahlungen as $z) {
            $liste[$z->get('richtung')][] = $this->zeile($z);
        }

        $summe = fn (array $zeilen) => round(array_sum(array_column($zeilen, 'monatlich')), 2);
        $ein = $summe($liste['Einnahme']);
        $aus = $summe($liste['Ausgabe']);

        return ['einnahmen' => $liste['Einnahme'], 'ausgaben' => $liste['Ausgabe'], 'summeEinnahmen' => $ein,
            'summeAusgaben' => $aus, 'saldo' => round($ein - $aus, 2)];
    }

    /**
     * Alle Zahlungen der Person (auch beendete und künftige), neueste zuerst.
     *
     * @return list<array<string, mixed>>
     */
    public function alle(string $personId): array
    {
        return array_map(fn ($z) => $this->zeile($z) + ['richtung' => $z->get('richtung')], iterator_to_array(
            $this->entityManager->getRDBRepository('BetreuungZahlung')->where(['betreuterId' => $personId])
                ->order('beginn', 'DESC')->find()));
    }

    public function monatlich(Entity $z): float
    {
        return round((float) $z->get('betrag') / (self::TEILER[$z->get('turnus')] ?? 1), 2);
    }

    /** Vor dem Speichern: Zuständigkeit von der Person; Folgezahlung beendet die vorherige am Vortag. */
    public function vorbereiten(Entity $z): void
    {
        $person = $z->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $z->get('betreuterId')) : null;

        if ($person && $z->isNew()) {
            $z->get('assignedUserId') || $z->set('assignedUserId', $person->get('assignedUserId'));
            $z->getLinkMultipleIdList('teams') || $z->set('teamsIds', $person->getLinkMultipleIdList('teams'));
        }

        $vorher = $z->isNew() && $z->get('vorgaengerId') ? $this->entityManager->getEntityById('BetreuungZahlung', $z->get('vorgaengerId')) : null;
        $vortag = $z->get('beginn') ? date('Y-m-d', strtotime($z->get('beginn') . ' -1 day')) : null;

        if ($vorher && $vortag && (!$vorher->get('ende') || $vorher->get('ende') > $vortag)) {
            $vorher->set('ende', $vortag);
            $vorher->set('weiterbewilligung', false);
            $this->entityManager->saveEntity($vorher);
        }
    }

    /** Nach dem Speichern: Aufgabe „Weiterbewilligung beantragen“ anlegen, verschieben oder abbrechen. */
    public function aufgabe(Entity $z): void
    {
        $offen = $this->entityManager->getRDBRepository('Task')
            ->where(['zahlungId' => $z->getId(), 'status!=' => self::ERLEDIGT])
            ->findOne();

        if (!$z->get('weiterbewilligung') || !$z->get('ende')) {
            if ($offen) {
                $offen->set('status', 'Canceled');
                $this->entityManager->saveEntity($offen);
            }

            return;
        }

        $faellig = date('Y-m-d', strtotime($z->get('ende') . ' -' . self::VORLAUF_WOCHEN . ' weeks'));

        if ($offen) {
            if ($offen->get('dateEndDate') !== $faellig) {
                $offen->set('dateEndDate', $faellig);
                $this->entityManager->saveEntity($offen);
            }

            return;
        }

        $this->entityManager->createEntity('Task', [
            'name' => 'Weiterbewilligung beantragen: ' . $z->get('name'),
            'fristart' => 'Antrag',
            'status' => 'Not Started',
            'dateEndDate' => $faellig,
            'zahlungId' => $z->getId(),
            'parentType' => 'Betreuter',
            'parentId' => $z->get('betreuterId'),
            'assignedUserId' => $z->get('assignedUserId'),
            'teamsIds' => $z->getLinkMultipleIdList('teams'),
            'description' => 'Bewilligt bis ' . date('d.m.Y', strtotime($z->get('ende'))) . '. Weiterbewilligungsantrag rechtzeitig stellen; '
                . 'den neuen Bescheid als Folgezahlung erfassen.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function zeile(Entity $z): array
    {
        $partner = $z->get('partnerId') ? $this->entityManager->getEntityById((string) $z->get('partnerType'), $z->get('partnerId')) : null;

        return [
            'id' => $z->getId(),
            'bezeichnung' => (string) $z->get('name'),
            'partner' => (string) $partner?->get('name'),
            'turnus' => (string) $z->get('turnus'),
            'kategorie' => (string) $z->get('kategorie'),
            'leistungsart' => (string) $z->get('leistungsart'),
            'betrag' => round((float) $z->get('betrag'), 2),
            'monatlich' => $this->monatlich($z),
            'beginn' => $z->get('beginn'),
            'ende' => $z->get('ende'),
        ];
    }
}
