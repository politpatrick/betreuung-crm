<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungRegistrierung;

use Espo\Core\Hook\Hook\AfterSave;
use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Registrierung\Registrierung as Werkzeug;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Registrierung: Name, Zuständigkeit, nächste Vorlage; danach die Aufgaben (Tools/Registrierung).
 */
class Registrierung implements BeforeSave, AfterSave
{
    public function __construct(private Werkzeug $werkzeug) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $this->werkzeug->vorbereiten($entity);
    }

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        $this->werkzeug->aufgaben($entity);
    }
}
