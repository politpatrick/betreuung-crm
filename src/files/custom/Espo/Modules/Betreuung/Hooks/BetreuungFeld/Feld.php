<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungFeld;

use Espo\Core\Hook\Hook\AfterRemove;
use Espo\Core\Hook\Hook\BeforeRemove;
use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Felder\EigeneFelder;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\RemoveOptions;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Eigenes Feld: Feld an der Person anlegen bzw. nachziehen, Löschen nur ohne Einträge (Tools/Felder/EigeneFelder).
 */
class Feld implements BeforeSave, BeforeRemove, AfterRemove
{
    public function __construct(private EigeneFelder $felder) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $this->felder->speichern($entity);
    }

    public function beforeRemove(Entity $entity, RemoveOptions $options): void
    {
        $this->felder->loeschenPruefen($entity);
    }

    public function afterRemove(Entity $entity, RemoveOptions $options): void
    {
        $this->felder->entfernen($entity);
    }
}
