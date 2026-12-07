<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\Task;

use Espo\Core\Hook\Hook\AfterSave;
use Espo\Modules\Betreuung\Tools\Aufgaben\Aufgabenvorlagen;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Ergebnis einer erledigten Aufgabe als neuen Stand ihrer Stammblatt-Zeile übernehmen.
 */
class StammblattRueckfluss implements AfterSave
{
    public static int $order = 40;

    public function __construct(private Aufgabenvorlagen $aufgabenvorlagen) {}

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        $this->aufgabenvorlagen->rueckfluss($entity);
    }
}
