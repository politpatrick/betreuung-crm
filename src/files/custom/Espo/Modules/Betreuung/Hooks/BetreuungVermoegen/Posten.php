<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungVermoegen;

use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Vermoegen\Vermoegen;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Vermögensposten: Zuständigkeit von der betreuten Person.
 */
class Posten implements BeforeSave
{
    public function __construct(private Vermoegen $vermoegen) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $this->vermoegen->vorbereitenPosten($entity);
    }
}
