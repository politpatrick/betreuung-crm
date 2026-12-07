<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungMerkmal;

use Espo\Core\Hook\Hook\AfterSave;
use Espo\Modules\Betreuung\Tools\Aufgaben\Aufgabenvorlagen;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Nach dem Speichern eines Merkmals: gewählte Institutionen und Kontakte werden Beteiligte der Person (ohne Rolle
 * bekommen sie die erste Rolle der Zeile); eine neu gewählte Aufgabenvorlage legt ihre Aufgaben zu dieser Zeile an,
 * im Themen-Vorgang (Vorschlag der Vorlage) – einmal je Auswahl.
 */
class Folgen implements AfterSave
{
    public static int $order = 20;

    public function __construct(
        private EntityManager $entityManager,
        private Beteiligte $beteiligte,
        private Stammblatt $stammblatt,
        private Aufgabenvorlagen $aufgabenvorlagen,
    ) {}

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        $person = $entity->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $entity->get('betreuterId')) : null;

        if (!$person) {
            return;
        }

        $rolle = $this->stammblatt->rollenDerZeile((string) $entity->get('bereich'), (string) $entity->get('merkmal'))[0] ?? '';
        $vorhanden = [];

        foreach ($this->beteiligte->liste($person->getId()) as $z) {
            $vorhanden[$z['typ'] . ':' . $z['id']] = $z['rolle'];
        }

        foreach (['Account' => 'institutionen', 'Contact' => 'kontakte'] as $typ => $feld) {
            foreach ($entity->has($feld . 'Ids') ? (array) $entity->get($feld . 'Ids') : [] as $id) {
                $bisher = $vorhanden[$typ . ':' . $id] ?? null;

                if ($bisher === null || ($bisher === '' && $rolle !== '')) {
                    $this->beteiligte->setzen($person, $typ, $id, $rolle !== '' ? ['rolle' => $rolle] : []);
                }
            }
        }

        if ($entity->get('aufgabenvorlageId') && $entity->isAttributeChanged('aufgabenvorlageId')) {
            $vorlage = $this->entityManager->getEntityById('BetreuungAufgabenvorlage', $entity->get('aufgabenvorlageId'));

            $vorlage && $this->aufgabenvorlagen->anwenden($person, $vorlage, $this->aufgabenvorlagen->vorschlag($person, $vorlage)?->getId(),
                false, [(string) $entity->get('bereich'), (string) $entity->get('merkmal')]);
        }
    }
}
