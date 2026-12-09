<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungVertretung;

use Espo\Core\Hook\Hook\AfterRemove;
use Espo\Core\Hook\Hook\AfterSave;
use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Vertretung\Vertretungen;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use Espo\ORM\Repository\Option\RemoveOptions;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Vertretung: prüfen und benennen; nach dem Speichern sofort beginnen bzw. beenden (nicht erst mit dem nächtlichen Job);
 * beim Löschen einer laufenden Vertretung den Zugang entziehen.
 *
 * @implements BeforeSave<Entity>
 * @implements AfterSave<Entity>
 * @implements AfterRemove<Entity>
 */
class Vertretung implements BeforeSave, AfterSave, AfterRemove
{
    public function __construct(
        private Vertretungen $vertretungen,
        private EntityManager $entityManager,
        private User $user,
    ) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        Vertretungen::darfAnlegen($this->user, $entity);
        $this->vertretungen->vorbereiten($entity);
    }

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        // frische Kopie: dieselbe Instanz erneut zu speichern setzte ihre Änderungsmarken für spätere Hooks zurück
        $frisch = $this->entityManager->getEntityById('BetreuungVertretung', $entity->getId());

        if ($frisch) {
            $andere = !$entity->isNew() && ($entity->isAttributeChanged('vertreterId') || $entity->isAttributeChanged('vertretenerId'));

            $andere && $frisch->get('status') === Vertretungen::AKTIV
                ? $this->vertretungen->personenGeaendert($frisch, (string) ($entity->getFetched('vertreterId') ?: $frisch->get('vertreterId')))
                : $this->vertretungen->pruefen($frisch);
            $entity->set(['status' => $frisch->get('status'), 'hinzugefuegteTeams' => $frisch->get('hinzugefuegteTeams')]);
        }
    }

    public function afterRemove(Entity $entity, RemoveOptions $options): void
    {
        $entity->get('status') === Vertretungen::AKTIV && $this->vertretungen->beenden($entity);
    }
}
