<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\Account;

use Espo\Core\Hook\Hook\BeforeRemove;
use Espo\Modules\Betreuung\Tools\Beteiligte\Loeschsperre as Sperre;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\RemoveOptions;

/**
 * Nicht löschen, solange eine Rolle in einer Akte besteht (Tools/Beteiligte/Loeschsperre).
 */
class Loeschsperre implements BeforeRemove
{
    public function __construct(private Sperre $sperre) {}

    public function beforeRemove(Entity $entity, RemoveOptions $options): void
    {
        $this->sperre->pruefen($entity);
    }
}
