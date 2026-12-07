<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungAngabe;

use Espo\Core\Hook\Hook\BeforeSave;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Angabe: Bezeichnung ohne Rand-Leerzeichen, Kode groß; Zuständigkeit und Teams von der betreuten Person.
 */
class Angabe implements BeforeSave
{
    public function __construct(private EntityManager $entityManager) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $entity->set('name', trim((string) $entity->get('name')));
        $entity->get('code') !== null && $entity->set('code', mb_strtoupper(trim((string) $entity->get('code'))) ?: null);
        $person = $entity->get('betreuterId') ? $this->entityManager->getEntityById('Betreuter', $entity->get('betreuterId')) : null;

        if ($person) {
            $entity->get('assignedUserId') || $entity->set('assignedUserId', $person->get('assignedUserId'));
            $entity->getLinkMultipleIdList('teams') || $entity->set('teamsIds', $person->getLinkMultipleIdList('teams'));
        }
    }
}
