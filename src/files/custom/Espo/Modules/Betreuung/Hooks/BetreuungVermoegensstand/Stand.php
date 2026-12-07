<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungVermoegensstand;

use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Vermoegen\Vermoegen;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Stand eines Vermögenspostens: Name, Person und Zuständigkeit vom Posten.
 */
class Stand implements BeforeSave
{
    public function __construct(private Vermoegen $vermoegen) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $this->vermoegen->vorbereitenStand($entity);
    }
}
