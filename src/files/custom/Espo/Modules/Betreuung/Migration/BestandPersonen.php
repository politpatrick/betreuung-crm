<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\InjectableFactory;
use Espo\Modules\Betreuung\Tools\Adressbuch\Betreuungsgericht;
use Espo\Modules\Betreuung\Tools\Kontakte\LetzterKontakt;
use Espo\ORM\EntityManager;

/**
 * Bestand an Personen und Vorgängen: letzter persönlicher Kontakt aus Terminen und Anrufen, Betreuungsgericht aus dem
 * Vorgang „Rechtliche Betreuung“, umbenannte Statuswerte (Person „Beendet“ → „Aufgehoben“, Vorgänge Offen/Ruhend/Abgeschlossen),
 * umbenannte Aufgabenbereiche („Fernmeldeverkehr“ → „Telekommunikation“).
 */
class BestandPersonen implements Schritt
{
    public function __construct(
        private EntityManager $entityManager,
        private InjectableFactory $factory,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $em = $this->entityManager;

        // „Letzter persönlicher Kontakt“ aus vorhandenen Terminen und Anrufen
        $this->factory->create(LetzterKontakt::class)->alle();

        // Betreuungsgericht der Person = Institution des Vorgangs „Rechtliche Betreuung“
        $this->factory->create(Betreuungsgericht::class)->alle();

        // Status der Person: „Beendet“ heißt seit 1.9 „Aufgehoben“ (Glossar: Betreuungsende)
        $em->getPDO()->exec("UPDATE betreuter SET status = 'Aufgehoben' WHERE status = 'Beendet'");

        // Aufgabenbereich „Fernmeldeverkehr“ heißt seit 1.75 wie im Gesetz „Telekommunikation“ (§ 1815 Abs. 2 Nr. 5 BGB)
        $em->getPDO()->exec("UPDATE betreuter SET aufgabenkreise = REPLACE(aufgabenkreise, '\"Fernmeldeverkehr\"', '\"Telekommunikation\"')
            WHERE aufgabenkreise LIKE '%\"Fernmeldeverkehr\"%'");

        // Status der Vorgänge: Offen / Ruhend / Abgeschlossen
        $em->getPDO()->exec("UPDATE `case` SET status = CASE
            WHEN status IN ('New', 'Assigned') THEN 'Offen'
            WHEN status = 'Pending' THEN 'Ruhend'
            WHEN status IN ('Closed', 'Rejected', 'Duplicate') THEN 'Abgeschlossen'
            ELSE status END
            WHERE status IN ('New', 'Assigned', 'Pending', 'Closed', 'Rejected', 'Duplicate')");
    }
}
