<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Hooks\BetreuungMitteilung;

use Espo\Core\Hook\Hook\AfterRemove;
use Espo\Core\Hook\Hook\AfterSave;
use Espo\Core\Hook\Hook\BeforeSave;
use Espo\Modules\Betreuung\Tools\Registrierung\Registrierung;
use Espo\ORM\Entity;
use Espo\ORM\Repository\Option\RemoveOptions;
use Espo\ORM\Repository\Option\SaveOptions;

/**
 * Mitteilung an die Stammbehörde: Name und Zuständigkeit; danach ihre Aufgabe (Tools/Registrierung).
 */
class Mitteilung implements BeforeSave, AfterSave, AfterRemove
{
    public function __construct(private Registrierung $registrierung) {}

    public function beforeSave(Entity $entity, SaveOptions $options): void
    {
        $this->registrierung->mitteilungVorbereiten($entity);
    }

    public function afterSave(Entity $entity, SaveOptions $options): void
    {
        $this->registrierung->mitteilungAufgabe($entity);
    }

    public function afterRemove(Entity $entity, RemoveOptions $options): void
    {
        $this->registrierung->mitteilungAufgabe($entity, true);
    }
}
