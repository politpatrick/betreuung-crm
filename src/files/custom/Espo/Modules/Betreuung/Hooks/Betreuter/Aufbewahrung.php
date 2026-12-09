<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\Betreuter;

use Espo\Core\Hook\Hook\AfterSave;
use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Loeschung\Aufbewahrung as Frist;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * „Aufbewahrung bis“: von Hand geändert → bleibt (aufbewahrungVonHand); Statuswechsel → neu berechnen bzw. leeren.
 *
 * @implements BeforeSave<Entity>
 * @implements AfterSave<Entity>
 */
class Aufbewahrung implements BeforeSave, AfterSave
{
    /** zuletzt: andere Hooks sehen den Statuswechsel noch als Änderung */
    public static int $order = 100;

    public function __construct(
        private Frist $frist,
        private EntityManager $entityManager,
    ) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        if (!$entity->isNew() && $entity->isAttributeChanged('aufbewahrungBis') && !$options->get(Frist::OPTION)) {
            $entity->set('aufbewahrungVonHand', (bool) $entity->get('aufbewahrungBis'));
        }
    }

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        // eine frische Kopie speichern – das Speichern derselben Instanz setzte ihre Änderungsmarken zurück
        $frisch = $entity->isAttributeChanged('status') ? $this->entityManager->getEntityById('Betreuter', $entity->getId()) : null;

        if ($frisch) {
            $this->frist->aktualisieren($frisch);
            $entity->setMultiple(['aufbewahrungBis' => $frisch->get('aufbewahrungBis'), 'aufbewahrungVonHand' => $frisch->get('aufbewahrungVonHand')]);
        }
    }
}
