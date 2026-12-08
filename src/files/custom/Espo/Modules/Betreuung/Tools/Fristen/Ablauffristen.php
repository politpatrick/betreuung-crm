<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Fristen;

use Espo\Core\Utils\Metadata;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\Modules\Betreuung\Tools\Vorgaenge\Themen;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Ablauffristen aus „bis“-Feldern der Themenkarten (metadata/app/betreuungAblauffristen: Titel, Vorlauf in Wochen): je
 * Feld höchstens eine offene Aufgabe (Task.fristFeld) an der Stammblatt-Zeile des Feldes, im offenen Themen-Vorgang der
 * Zeile, sonst an der Person. Neues Datum verschiebt sie, ohne Datum wird sie abgebrochen; nach Betreuungsende keine neuen.
 */
class Ablauffristen
{
    public const FRISTART = 'Ablauf/Verlängerung';
    private const ERLEDIGT = ['Completed', 'Canceled'];

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Stammblatt $stammblatt,
        private Themen $themen,
    ) {}

    /** @return array<string, array{titel: string, wochen: int}> */
    public function felder(): array
    {
        return (array) $this->metadata->get(['app', 'betreuungAblauffristen', 'felder']);
    }

    public function fuerFeld(Entity $person, string $feld): void
    {
        $def = $this->felder()[$feld] ?? null;

        if (!$def) {
            return;
        }

        $bis = $person->get($feld);
        $offen = $this->entityManager->getRDBRepository('Task')
            ->where(['betreuterId' => $person->getId(), 'fristFeld' => $feld, 'status!=' => self::ERLEDIGT])
            ->findOne();
        $name = $def['titel'] . ($bis ? ' (bis ' . date('d.m.Y', strtotime($bis)) . ')' : '');

        if (!$bis) {
            $offen && $this->entityManager->saveEntity($offen->set('status', 'Canceled'));

            return;
        }

        $faellig = date('Y-m-d', strtotime($bis . ' -' . (int) $def['wochen'] . ' weeks'));

        if ($offen) {
            $offen->get('dateEndDate') !== $faellig || $offen->get('name') !== $name
                ? $this->entityManager->saveEntity($offen->set(['dateEndDate' => $faellig, 'name' => $name])) : null;

            return;
        }

        if (Betreuungsende::beendet($person->get('status'))) {
            return;
        }

        [$bereich, $merkmal] = $this->zeile($feld);
        $vorgang = $bereich ? $this->vorgang($person, $bereich, $merkmal) : null;

        $this->entityManager->createEntity('Task', [
            'name' => $name,
            'fristart' => self::FRISTART,
            'fristFeld' => $feld,
            'status' => 'Not Started',
            'dateEndDate' => $faellig,
            'betreuterId' => $person->getId(),
            'parentType' => $vorgang ? 'Case' : 'Betreuter',
            'parentId' => $vorgang ?: $person->getId(),
            'stammblattBereich' => $bereich,
            'stammblattMerkmal' => $merkmal,
            'assignedUserId' => $person->get('assignedUserId'),
            'teamsIds' => $person->getLinkMultipleIdList('teams'),
        ]);
    }

    /** @return array{0: ?string, 1: ?string} Bereich und Merkmal der Themenkarte, zu der das Feld gehört */
    private function zeile(string $feld): array
    {
        foreach ($this->stammblatt->bereiche() as $b) {
            foreach ((array) ($b['angaben'] ?? []) as $merkmal => $karte) {
                if (in_array($feld, $karte['felder'] ?? [], true)) {
                    return [$b['name'], (string) $merkmal];
                }
            }
        }

        return [null, null];
    }

    private function vorgang(Entity $person, string $bereich, string $merkmal): ?string
    {
        $je = $this->themen->vorgaengeDerPerson($person->getId());

        foreach ($this->themen->fuerZeile($bereich, $merkmal) as $sv) {
            foreach ($je[$sv->getId()] ?? [] as $c) {
                if ($c['status'] !== 'Abgeschlossen') {
                    return $c['id'];
                }
            }
        }

        return null;
    }
}
