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
use Espo\Modules\Betreuung\Tools\Stammblatt\Zeilenbeteiligte;
use Espo\Modules\Betreuung\Tools\Vorgaenge\Themen;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Nach dem Speichern eines Merkmals: gewählte Institutionen und Kontakte werden Beteiligte der Person (ohne Rolle
 * bekommen sie die erste Rolle der Zeile), umgekehrt stehen die Beteiligten der Zeilen-Rollen auch am Merkmal (ein neuer
 * Stand übernimmt die des vorherigen); ein gewählter Vorgang ohne Thema bekommt den Standardvorgang der Zeile; eine
 * neu gewählte Aufgabenvorlage legt ihre Aufgaben zu dieser Zeile an – im gewählten Vorgang, sonst im Vorschlag der
 * Vorlage – einmal je Auswahl.
 */
class Folgen implements AfterSave
{
    public static int $order = 20;

    public function __construct(
        private EntityManager $entityManager,
        private Beteiligte $beteiligte,
        private Stammblatt $stammblatt,
        private Aufgabenvorlagen $aufgabenvorlagen,
        private Themen $themen,
        private Zeilenbeteiligte $zeilenbeteiligte,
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

        // Neuer Stand übernimmt die Beteiligten; Beteiligte der Zeilen-Rollen stehen auch am Merkmal
        $entity->isNew() && $this->zeilenbeteiligte->vonVorgaenger($entity);
        $this->zeilenbeteiligte->abgleichen($person);

        $vorgang = $entity->get('vorgangId') ? $this->entityManager->getEntityById('Case', $entity->get('vorgangId')) : null;
        $thema = $this->themen->fuerZeile((string) $entity->get('bereich'), (string) $entity->get('merkmal'))[0] ?? null;

        if ($vorgang && $thema && !$vorgang->get('standardvorgangId') && $vorgang->get('betreuterId') === $person->getId()) {
            $vorgang->set('standardvorgangId', $thema->getId());
            $this->entityManager->saveEntity($vorgang);
        }

        if ($entity->get('aufgabenvorlageId') && $entity->isAttributeChanged('aufgabenvorlageId')) {
            $vorlage = $this->entityManager->getEntityById('BetreuungAufgabenvorlage', $entity->get('aufgabenvorlageId'));

            $vorlage && $this->aufgabenvorlagen->anwenden($person, $vorlage,
                $vorgang?->getId() ?? $this->aufgabenvorlagen->vorschlag($person, $vorlage)?->getId(),
                false, [(string) $entity->get('bereich'), (string) $entity->get('merkmal')]);
        }
    }
}
