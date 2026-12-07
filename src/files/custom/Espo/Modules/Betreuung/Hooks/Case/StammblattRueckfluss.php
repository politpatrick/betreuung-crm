<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\Case;

use Espo\Core\Hook\Hook\AfterSave;
use Espo\Modules\Betreuung\Tools\Vorgaenge\Vorgangsvorlagen;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Ergebnis eines abgeschlossenen Vorgangs als neuen Stand seiner Stammblatt-Zeile übernehmen.
 */
class StammblattRueckfluss implements AfterSave
{
    public static int $order = 40;

    public function __construct(private Vorgangsvorlagen $vorgangsvorlagen) {}

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        $this->vorgangsvorlagen->rueckfluss($entity);
    }
}
