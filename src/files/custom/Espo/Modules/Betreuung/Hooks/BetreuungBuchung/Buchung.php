<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungBuchung;

use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Haushaltsbuch\Buchungen;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Kontobewegung: Name, Person und Zuständigkeit vom Konto bzw. der Kasse.
 */
class Buchung implements BeforeSave
{
    public function __construct(private Buchungen $buchungen) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $this->buchungen->vorbereiten($entity);
    }
}
