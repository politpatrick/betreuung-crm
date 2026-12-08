<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\Betreuter;

use Espo\Core\Hook\Hook\AfterSave;
use Espo\Modules\Betreuung\Tools\Fristen\Ablauffristen as Fristen;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * „bis“-Feld einer Themenkarte geändert (Rundfunkbefreiung, Ausweis …) → Ablauf-Aufgabe anlegen, verschieben oder abbrechen.
 */
class Ablauffristen implements AfterSave
{
    public static int $order = 21;

    public function __construct(private Fristen $fristen) {}

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        foreach (array_keys($this->fristen->felder()) as $feld) {
            ($entity->isNew() ? $entity->get($feld) : $entity->isAttributeChanged($feld)) && $this->fristen->fuerFeld($entity, $feld);
        }
    }
}
