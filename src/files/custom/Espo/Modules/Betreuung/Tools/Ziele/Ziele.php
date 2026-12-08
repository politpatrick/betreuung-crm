<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Ziele;

use Espo\Core\Utils\Metadata;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Ziele der betreuten Person (ADR 0014): je Stammblatt-Zeile in der Themenkarte, Maßnahmen als Aufgaben am Ziel mit
 * Unterstützungsform. Für Berichte die Texte zu 5.1 (Wünsche), 5.2 (offene Ziele, Umsetzung) und 5.3 (Maßnahmen je Ziel).
 */
class Ziele
{
    public const OFFEN = ['offen', 'in Arbeit'];
    private const ERLEDIGT = ['Completed', 'Canceled'];

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
    ) {}

    /** Vor dem Speichern: Stand-Datum beim Abschluss setzen bzw. beim Wiederöffnen leeren; Zuständigkeit von der Person. */
    public function vorbereiten(Entity $z): void
    {
        $z->set('name', trim((string) $z->get('name')));

        if (in_array($z->get('stand'), self::OFFEN, true)) {
            $z->set('standAm', null);
        } elseif (!$z->get('standAm') || $z->isAttributeChanged('stand') && !$z->isAttributeChanged('standAm')) {
            $z->set('standAm', date('Y-m-d'));
        }

        $person = $z->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $z->get('betreuterId')) : null;

        if ($person) {
            $z->get('assignedUserId') || $z->set('assignedUserId', $person->get('assignedUserId'));
            $z->getLinkMultipleIdList('teams') || $z->set('teamsIds', $person->getLinkMultipleIdList('teams'));
        }
    }

    /**
     * Ziele je Stammblatt-Zeile („bereich|merkmal“): offene und im letzten Jahr abgeschlossene, mit Zahl der Aufgaben.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function jeZeile(string $personId): array
    {
        $grenze = date('Y-m-d', strtotime('-1 year'));
        $liste = [];

        foreach ($this->ziele($personId) as $z) {
            if (!in_array($z->get('stand'), self::OFFEN, true) && (string) $z->get('standAm') < $grenze) {
                continue;
            }

            [$n, $erledigt] = $this->aufgabenZahl($z->getId());
            $liste[$z->get('bereich') . '|' . $z->get('merkmal')][] = ['id' => $z->getId(), 'name' => (string) $z->get('name'),
                'stand' => (string) $z->get('stand'), 'standAm' => $z->get('standAm'), 'zielDatum' => $z->get('zielDatum'),
                'wunsch' => (string) $z->get('wunsch'), 'aufgaben' => $n, 'erledigt' => $erledigt];
        }

        return $liste;
    }

    /**
     * Platzhalter für Berichte: ziele.wuensche (5.1), ziele.offen und ziele.umsetzung (5.2), ziele.massnahmen (5.3) und
     * die Tabellenliste ziele. $von = Beginn des Berichtszeitraums (null: ohne Untergrenze).
     *
     * @return array<string, string|list<array<string, string>>>
     */
    public function platzhalter(Entity $person, ?string $von, string $stichtag): array
    {
        $d = fn (?string $x) => $x ? date('d.m.Y', strtotime($x)) : '';
        $label = fn (?string $b) => $this->bereichLabel((string) $b);
        $ziele = array_values(array_filter($this->ziele($person->getId()),
            fn ($z) => substr((string) $z->get('createdAt'), 0, 10) <= $stichtag));

        $wuensche = [];

        foreach ($this->entityManager->getRDBRepository('BetreuungMerkmal')->where(['betreuterId' => $person->getId(),
            'wunsch!=' => null, 'OR' => [['gueltigAb' => null], ['gueltigAb<=' => $stichtag]],
            'AND' => [['OR' => [['gueltigBis' => null], ['gueltigBis>=' => $stichtag]]]]])->order('createdAt')->find() as $m) {
            trim((string) $m->get('wunsch')) !== '' && $wuensche[] = $label($m->get('bereich')) . ' – ' . $m->get('merkmal') . ': ' . trim((string) $m->get('wunsch'));
        }

        foreach ($ziele as $z) {
            trim((string) $z->get('wunsch')) !== '' && $wuensche[] = $label($z->get('bereich')) . ' – ' . $z->get('name') . ': ' . trim((string) $z->get('wunsch'));
        }

        $offen = $umsetzung = $massnahmen = $zeilen = [];

        foreach ($ziele as $z) {
            $stand = (string) $z->get('stand');
            $istOffen = in_array($stand, self::OFFEN, true);
            $istOffen && $offen[] = $label($z->get('bereich')) . ': ' . $z->get('name')
                . ($z->get('zielDatum') ? ' (bis ' . $d($z->get('zielDatum')) . ')' : '') . ' – ' . $stand;

            if ($istOffen || !$von || (string) $z->get('standAm') >= $von) {
                $umsetzung[] = $z->get('name') . ': ' . $stand . ($z->get('standAm') ? ' am ' . $d($z->get('standAm')) : '')
                    . (trim((string) $z->get('begruendung')) !== '' ? ' – ' . trim((string) $z->get('begruendung')) : '');
            }

            $schritte = [];

            foreach ($this->entityManager->getRDBRepository('Task')->where(['zielId' => $z->getId(), 'status!=' => 'Canceled'])
                ->order('dateEndDate')->find() as $a) {
                $form = $a->get('unterstuetzungsform') ? ' (' . $a->get('unterstuetzungsform') . ')' : '';
                $datum = (string) $a->get('dateEndDate');

                if ($a->get('status') === 'Completed') {
                    (!$von || $datum >= $von) && $datum <= $stichtag
                        && $schritte[] = '– durchgeführt ' . $d($datum) . ': ' . $a->get('name') . $form;
                } else {
                    $schritte[] = '– beabsichtigt' . ($datum ? ' bis ' . $d($datum) : '') . ': ' . $a->get('name') . $form;
                }
            }

            $schritte && $massnahmen[] = $z->get('name') . ":\n" . implode("\n", $schritte);
            $zeilen[] = ['name' => (string) $z->get('name'), 'bereich' => $label($z->get('bereich')), 'merkmal' => (string) $z->get('merkmal'),
                'wunsch' => (string) $z->get('wunsch'), 'zielDatum' => $d($z->get('zielDatum')), 'stand' => $stand,
                'standAm' => $d($z->get('standAm')), 'begruendung' => (string) $z->get('begruendung')];
        }

        return [
            'ziele.wuensche' => implode("\n", $wuensche),
            'ziele.offen' => implode("\n", $offen),
            'ziele.umsetzung' => implode("\n", $umsetzung),
            'ziele.massnahmen' => implode("\n\n", $massnahmen),
            'ziele' => $zeilen,
        ];
    }

    /** Altes Freitext-Ziel eines Merkmals als Ziel übernehmen; false, wenn es dieses Ziel an der Zeile schon gibt. */
    public function uebernehmen(string $personId, string $bereich, string $merkmal, string $text): bool
    {
        $name = mb_substr(trim($text), 0, 255);

        if ($name === '' || $this->entityManager->getRDBRepository('BetreuungZiel')
            ->where(['betreuterId' => $personId, 'bereich' => $bereich, 'merkmal' => $merkmal, 'name' => $name])->findOne()) {
            return false;
        }

        $this->entityManager->createEntity('BetreuungZiel', ['betreuterId' => $personId, 'bereich' => $bereich,
            'merkmal' => $merkmal, 'name' => $name, 'stand' => 'offen']);

        return true;
    }

    /** @return list<Entity> */
    private function ziele(string $personId): array
    {
        return iterator_to_array($this->entityManager->getRDBRepository('BetreuungZiel')
            ->where(['betreuterId' => $personId])->order('nummer')->find());
    }

    /** @return array{0: int, 1: int} */
    private function aufgabenZahl(string $zielId): array
    {
        $repo = $this->entityManager->getRDBRepository('Task');

        return [$repo->where(['zielId' => $zielId, 'status!=' => 'Canceled'])->count(),
            $repo->where(['zielId' => $zielId, 'status' => 'Completed'])->count()];
    }

    private function bereichLabel(string $bereich): string
    {
        foreach ((array) $this->metadata->get(['app', 'betreuungStammblatt', 'bereiche']) as $b) {
            if ($b['name'] === $bereich) {
                return (string) $b['label'];
            }
        }

        return $bereich;
    }
}
