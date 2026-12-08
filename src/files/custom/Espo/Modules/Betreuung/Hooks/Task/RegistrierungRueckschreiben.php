<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\Task;

use Espo\Core\Hook\Hook\AfterSave;
use Espo\Modules\Betreuung\Tools\Registrierung\Registrierung;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Registrierungs-Aufgabe erledigt (Vorlage, VBVG-Mitteilung, Sachkunde) → Datum in der Registrierung setzen.
 */
class RegistrierungRueckschreiben implements AfterSave
{
    public function __construct(private Registrierung $registrierung) {}

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        if ($entity->get('registrierungId') && $entity->isAttributeChanged('status') && $entity->get('status') === 'Completed') {
            $this->registrierung->erledigt($entity);
        }
    }
}
