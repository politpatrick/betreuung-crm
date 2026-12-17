<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use Espo\Core\Container;
use Espo\Core\InjectableFactory;
use Espo\Modules\Betreuung\Migration;

/**
 * Läuft nach der Installation und nach jedem Upgrade der Erweiterung „Betreuung“: die Schritte in dieser Reihenfolge,
 * jeder wiederholbar (legt nur an, was fehlt, überschreibt keine Änderungen von Hand). Neue Migration = neue Klasse in
 * Modules/Betreuung/Migration, hier an der passenden Stelle eintragen (Plan 18).
 */
class AfterInstall
{
    private const SCHRITTE = [
        Migration\Einstellungen::class,
        Migration\Rollen::class,
        Migration\Jobs::class,
        Migration\Vorlagen::class,
        Migration\Kataloge::class,
        Migration\BestandAkten::class,
        Migration\Menue::class,
        Migration\AlteFormeln::class,
        Migration\Abrechnungsentwuerfe::class,
        Migration\Auswahllisten::class,
        Migration\FreitextInAuswahl::class,
        Migration\BestandAdressbuch::class,
        Migration\Stammbehoerde::class,
        Migration\Kontaktnachweise::class,
        Migration\BestandPersonen::class,
        Migration\BestandZuordnungen::class,
        Migration\Leistungsarten::class,
        Migration\Ibans::class,
        Migration\OnlyofficeFreigabe::class,
        Migration\Dokumenttypen::class,
        Migration\DokumenttypAbgleich::class,
        Migration\Cockpit::class,
    ];

    public function run(Container $container, array $params = []): void
    {
        $factory = $container->getByClass(InjectableFactory::class);

        foreach (self::SCHRITTE as $klasse) {
            /** @var Migration\Schritt $schritt */
            $schritt = $factory->create($klasse);
            $schritt->ausfuehren(__DIR__);
        }
        // Neuer Stempel für die Dateien im Browser: sonst laden offene Browser und die Mac-App weiter die alten
        // Skripte und Stile aus ihrem Zwischenspeicher (Fehler 15.12.2026: Änderungen kamen nicht an)
        $container->getByClass(\Espo\Core\DataManager::class)->updateCacheTimestamp();
    }
}
