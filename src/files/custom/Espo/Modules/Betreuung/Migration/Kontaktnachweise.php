<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\Utils\Config;
use Espo\Core\Utils\Config\ConfigWriter;
use Espo\ORM\EntityManager;

/**
 * Kontaktnachweise (Plan 25, ADR 0019): Termin ist das eine Objekt für Termin, Telefonat und Aktennotiz.
 * - Bestand: „mit wem“ leer → „mit der Person“ (so wurde bisher gezählt); Erstgespräche bekommen die Gesprächsführung
 *   „Erstgespräch“.
 * - Einmalig: „Anruf“ aus Menü, Schnellerfassung und Aktivitäten (dort entstehen neue Einträge); Verlauf und Kalender
 *   zeigen alte Anrufe weiter. Ein Merker verhindert, dass ein von Hand wieder eingetragener Anruf erneut verschwindet.
 */
class Kontaktnachweise implements Schritt
{
    public function __construct(
        private EntityManager $entityManager,
        private Config $config,
        private ConfigWriter $configWriter,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $this->entityManager->getPDO()->exec("UPDATE meeting SET mit_wem = 'mit der Person' WHERE mit_wem IS NULL OR mit_wem = ''");
        // 1.50.1: Erstgespräche tragen die Gesprächsführung „Erstgespräch“
        $this->entityManager->getPDO()->exec("UPDATE meeting SET leitfaden = 'Erstgespräch'
            WHERE kontaktart = 'Erstgespräch' AND (leitfaden IS NULL OR leitfaden = '')");

        if ($this->config->get('betreuungAnrufAusgeblendet')) {
            return;
        }

        foreach (['tabList', 'quickCreateList', 'activitiesEntityList'] as $liste) {
            $werte = $this->config->get($liste) ?? [];
            $ohne = array_values(array_filter($werte, fn ($w) => $w !== 'Call'));
            $ohne !== $werte && $this->configWriter->set($liste, $ohne);
        }

        $this->configWriter->set('betreuungAnrufAusgeblendet', true);
        $this->configWriter->save();
    }
}
