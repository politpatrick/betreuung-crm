<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Migration;

use Espo\Core\Utils\Config;
use Espo\Core\Utils\Config\ConfigWriter;

/**
 * Menü: den Eintrag aus 1.15.0 (Vorgangsvorlage) entfernen und einmalig je Funktion den Menüpunkt setzen – „Vorlagen“
 * (fasst die Vorlagen-Einträge zusammen), „Registrierung“, „Vertretungen“, „Auswertungen“, „Unterwegs“. Ein Merker in
 * der Config verhindert, dass ein von Hand entfernter Menüpunkt wiederkommt.
 */
class Menue implements Schritt
{
    public function __construct(
        private Config $config,
        private ConfigWriter $configWriter,
    ) {}

    public function ausfuehren(string $dateien): void
    {
        $config = $this->config;
        $configWriter = $this->configWriter;
        $tabList = $config->get('tabList') ?? [];
        $neu = array_values(array_diff($tabList, ['BetreuungVorgangsvorlage']));

        // Einmalig: die Vorlagen-Einträge zu einem Menüpunkt „Vorlagen“ (Seite mit Reitern) zusammenfassen
        $menueNeu = !$config->get('betreuungVorlagenMenue');

        if ($menueNeu) {
            $vorlagen = ['BetreuungStandardvorgang', 'BetreuungAufgabenvorlage', 'BetreuungBriefvorlage', 'BetreuungAbrechnungsvorlage'];
            $stelle = min(array_keys(array_filter($neu, fn ($t) => in_array($t, $vorlagen, true))) ?: [count($neu)]);
            $neu = array_values(array_filter($neu, fn ($t) => !in_array($t, $vorlagen, true)));
            in_array('BetreuungVorlagen', $neu, true) || array_splice($neu, min($stelle, count($neu)), 0, ['BetreuungVorlagen']);
            $configWriter->set('betreuungVorlagenMenue', true);
        }

        // Einmalig: Menüpunkt „Registrierung“ (BtOG) nach „Vorlagen“
        $registrierungNeu = !$config->get('betreuungRegistrierungMenue');

        if ($registrierungNeu) {
            in_array('BetreuungRegistrierung', $neu, true) || array_splice($neu,
                ($i = array_search('BetreuungVorlagen', $neu, true)) === false ? count($neu) : $i + 1, 0, ['BetreuungRegistrierung']);
            $configWriter->set('betreuungRegistrierungMenue', true);
        }

        // Einmalig: Menüpunkt „Vertretungen“ nach „Registrierung“
        if (!$config->get('betreuungVertretungMenue')) {
            in_array('BetreuungVertretung', $neu, true) || array_splice($neu,
                ($i = array_search('BetreuungRegistrierung', $neu, true)) === false ? count($neu) : $i + 1, 0, ['BetreuungVertretung']);
            $configWriter->set('betreuungVertretungMenue', true);
        }

        // Einmalig: Menüpunkt „Auswertungen“ nach „Vertretungen“
        if (!$config->get('betreuungAuswertungMenue')) {
            in_array('BetreuungAuswertung', $neu, true) || array_splice($neu,
                ($i = array_search('BetreuungVertretung', $neu, true)) === false ? count($neu) : $i + 1, 0, ['BetreuungAuswertung']);
            $configWriter->set('betreuungAuswertungMenue', true);
        }

        // Einmalig: Menüpunkt „Unterwegs“ (Handy-Seite für Hausbesuche) nach „Betreute Personen“
        $unterwegsNeu = !$config->get('betreuungUnterwegsMenue');

        if ($unterwegsNeu) {
            in_array('BetreuungUnterwegs', $neu, true) || array_splice($neu,
                ($i = array_search('Betreuter', $neu, true)) === false ? 0 : $i + 1, 0, ['BetreuungUnterwegs']);
            $configWriter->set('betreuungUnterwegsMenue', true);
        }

        if ($neu !== $tabList || $menueNeu || $registrierungNeu || $unterwegsNeu) {
            $configWriter->set('tabList', $neu);
            $configWriter->save();
        }
    }
}
