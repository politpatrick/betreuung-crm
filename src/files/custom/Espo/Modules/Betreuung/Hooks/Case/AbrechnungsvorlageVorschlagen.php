<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\Case;

use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Verguetung\Vorlagenvorschlag;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Neuer Vorgang „Rechtliche Betreuung“: Abrechnungsvorlage nach der Vergütungsstufe der Betreuerin vorschlagen.
 */
class AbrechnungsvorlageVorschlagen implements BeforeSave
{
    public function __construct(private Vorlagenvorschlag $vorschlag) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        if ($entity->isNew() || $entity->isAttributeChanged('vorgangsart')) {
            $this->vorschlag->fuerNeuenVorgang($entity);
        }
    }
}
