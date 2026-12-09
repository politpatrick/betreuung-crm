<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\Common;

use Espo\Core\Hook\Hook\AfterRemove;
use Espo\Core\Hook\Hook\AfterSave;
use Espo\Modules\Betreuung\Tools\Protokoll\Verlauf;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\RemoveOptions;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Änderungsprotokoll (Plan 14c): Anlegen und Löschen von Einträgen der Akte im Verlauf der Person. Nicht bei
 * automatischem Speichern (silent) und nicht für importierte Kontobewegungen – dafür ein Eintrag je Kontoauszug.
 *
 * @implements AfterSave<Entity>
 * @implements AfterRemove<Entity>
 */
class AktenVerlauf implements AfterSave, AfterRemove
{
    public static int $order = 50;

    public function __construct(private Verlauf $verlauf) {}

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        if ($entity->isNew() && $this->erfassen($entity, $options->get('silent'))
            && !($entity->getEntityType() === 'BetreuungBuchung' && $entity->get('herkunft') === 'Import')) {
            $this->verlauf->objekt($entity, true);
        }
    }

    public function afterRemove(Entity $entity, RemoveOptions $options): void
    {
        $this->erfassen($entity, $options->get('silent')) && $this->verlauf->objekt($entity, false);
    }

    private function erfassen(Entity $entity, mixed $silent): bool
    {
        return !$silent && in_array($entity->getEntityType(), Verlauf::OBJEKTE, true);
    }
}
