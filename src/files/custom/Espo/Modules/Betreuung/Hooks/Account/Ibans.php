<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\Account;

use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Finanzen\Iban;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * IBANs (Plan 28): Prüfziffer prüfen, einheitlich kompakt speichern, leere und doppelte entfernen.
 */
class Ibans implements BeforeSave
{
    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        if ($entity->isNew() || $entity->isAttributeChanged('ibans')) {
            $entity->set('ibans', Iban::liste((array) ($entity->get('ibans') ?? [])));
        }
    }
}
