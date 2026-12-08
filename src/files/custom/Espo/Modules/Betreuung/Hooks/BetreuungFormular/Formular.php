<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungFormular;

use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Formulare\Formulare;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Formular: Felder des PDFs als Zuordnungszeilen vorbereiten.
 */
class Formular implements BeforeSave
{
    public function __construct(private Formulare $formulare) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $this->formulare->vorbereiten($entity);
    }
}
