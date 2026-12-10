<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\InjectableFactory;
use Espo\Modules\Betreuung\Tools\Adressbuch\PersonVerknuepfung;
use Espo\Modules\Betreuung\Tools\Fristen\AufgabePerson;
use Espo\Modules\Betreuung\Tools\Fristen\VorgangZuordnung;

/**
 * Zuordnungen nachziehen: Beteiligte vorhandener Dokumente und Vorgänge an den betreuten Personen, Berichtsaufgaben und
 * Vergütungsanträge an den Vorgang „Rechtliche Betreuung“, „Betreute Person“ an allen Aufgaben.
 */
class BestandZuordnungen implements Schritt
{
    public function __construct(
        private InjectableFactory $factory,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $this->factory->create(PersonVerknuepfung::class)->alle();
        $this->factory->create(VorgangZuordnung::class)->alle();
        $this->factory->create(AufgabePerson::class)->alle();
    }
}
