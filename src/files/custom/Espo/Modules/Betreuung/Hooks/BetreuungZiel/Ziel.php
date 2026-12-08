<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungZiel;

use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Ziele\Ziele;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Ziel: Stand-Datum und Zuständigkeit.
 */
class Ziel implements BeforeSave
{
    public function __construct(private Ziele $ziele) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $this->ziele->vorbereiten($entity);
    }
}
