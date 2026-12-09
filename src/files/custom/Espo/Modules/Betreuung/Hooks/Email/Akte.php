<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\Email;

use Espo\Core\Hook\Hook\AfterSave;
use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Core\ORM\Repository\Option\SaveOption;
use Espo\Entities\Email;
use Espo\Modules\Betreuung\Tools\Email\Zuordnung;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * E-Mail in der Akte (Plan 12): Akte und Vorgang aus dem Bezug (Person bzw. Vorgang); neu eingegangene Mails ohne Akte
 * automatisch zuordnen, wenn eindeutig (Bezug wird dann die Person, damit die Mail im Verlauf der Akte steht).
 *
 * @implements BeforeSave<Email>
 * @implements AfterSave<Email>
 */
class Akte implements BeforeSave, AfterSave
{
    public static int $order = 20;

    public function __construct(
        private Zuordnung $zuordnung,
        private EntityManager $entityManager,
    ) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $typ = $entity->get('parentType');
        $id = $entity->get('parentId');

        if ($typ === 'Case' && $id && ($entity->isAttributeChanged('parentId') || !$entity->get('betreuterId'))) {
            $vorgang = $this->entityManager->getEntityById('Case', $id);
            $vorgang?->get('betreuterId') && $entity->set(['betreuterId' => $vorgang->get('betreuterId'), 'vorgangId' => $vorgang->getId()]);
        } elseif ($typ === 'Betreuter' && $id && !$entity->get('betreuterId')) {
            $entity->set('betreuterId', $id);
        }
    }

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        if (!$entity->isNew() || $entity->get('betreuterId') || $entity->getStatus() !== Email::STATUS_ARCHIVED) {
            return;
        }

        $personId = $this->zuordnung->automatisch($entity);
        // frische Kopie: dieselbe Instanz erneut zu speichern setzte ihre Änderungsmarken für spätere Hooks zurück
        $frisch = $personId ? $this->entityManager->getEntityById('Email', $entity->getId()) : null;

        if ($frisch) {
            $frisch->set(['betreuterId' => $personId, 'parentType' => 'Betreuter', 'parentId' => $personId]);
            $this->entityManager->saveEntity($frisch, [SaveOption::SKIP_HOOKS => true]);
            $entity->set(['betreuterId' => $personId, 'parentType' => 'Betreuter', 'parentId' => $personId]);
        }
    }
}
