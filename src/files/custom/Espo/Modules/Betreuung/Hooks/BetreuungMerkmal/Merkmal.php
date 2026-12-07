<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungMerkmal;

use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Stammblatt-Merkmal: Name und Zuständigkeit.
 */
class Merkmal implements BeforeSave
{
    public function __construct(private Stammblatt $stammblatt) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $this->stammblatt->vorbereiten($entity);
    }
}
