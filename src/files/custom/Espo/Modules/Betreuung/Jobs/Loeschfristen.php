<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Jobs;

use Espo\Core\Job\JobDataLess;
use Espo\Modules\Betreuung\Tools\Fristen\Betreuungsende;
use Espo\Modules\Betreuung\Tools\Loeschung\Aufbewahrung;
use Espo\ORM\EntityManager;

/**
 * Täglich (Plan 14b): „Aufbewahrung bis“ aller beendeten Akten nachrechnen (Ende am Vorgang, Genehmigungen und
 * Abrechnungen ändern sich) und für abgelaufene Akten einmal die Aufgabe „Akte zur Löschung freigeben“ an die zuständige
 * Person – wieder, wenn die Frist verlängert wurde und erneut abläuft. Gelöscht wird nur nach Freigabe durch einen Admin.
 */
class Loeschfristen implements JobDataLess
{
    public function __construct(
        private EntityManager $entityManager,
        private Aufbewahrung $aufbewahrung,
    ) {}

    public function run(): void
    {
        $heute = date('Y-m-d');
        $aufgaben = $this->entityManager->getRDBRepository('Task');
        $beendet = [...Betreuungsende::STATUS, 'Archiviert'];

        foreach ($this->entityManager->getRDBRepository('Betreuter')->where(['status' => $beendet])->find() as $p) {
            $this->aufbewahrung->aktualisieren($p);
            $bis = $p->get('aufbewahrungBis');

            if (!$bis || $bis >= $heute
                || $aufgaben->where(['betreuterId' => $p->getId(), 'fristart' => Aufbewahrung::FRISTART, 'dateEndDate>=' => $bis])->findOne()) {
                continue;
            }

            $this->entityManager->createEntity('Task', [
                'name' => 'Akte zur Löschung freigeben',
                'status' => 'Not Started',
                'priority' => 'Normal',
                'fristart' => Aufbewahrung::FRISTART,
                'dateEndDate' => $heute,
                'betreuterId' => $p->getId(),
                'parentType' => 'Betreuter',
                'parentId' => $p->getId(),
                'assignedUserId' => $p->get('assignedUserId'),
                'description' => 'Die Aufbewahrung der Akte endete am ' . date('d.m.Y', strtotime($bis)) . ".\n"
                    . 'Ein Administrator gibt sie an der Person über das Menü ▾ „Zur Löschung freigeben“ frei – vorher bei Bedarf das '
                    . "Übergabepaket herunterladen.\nSoll die Akte länger bleiben: Feld „Aufbewahrung bis“ ändern und diese Aufgabe erledigen.",
            ]);
        }
    }
}
