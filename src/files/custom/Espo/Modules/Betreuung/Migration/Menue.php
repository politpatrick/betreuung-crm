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
 * der Config verhindert, dass ein von Hand entfernter Menüpunkt wiederkommt. Seit 1.47.2 stehen Vergütungsabrechnungen,
 * Registrierung, Vertretungen und Auswertungen unter einem Menüpunkt „Organisation“ (Seite mit Reitern).
 */
class Menue implements Schritt
{
    public function __construct(
        private Config $config,
        private ConfigWriter $configWriter,
    ) {}

    /** Menüpunkte unter „Organisation“ */
    public const ORGANISATION = ['BetreuungAbrechnung', 'BetreuungRegistrierung', 'BetreuungVertretung', 'BetreuungAuswertung'];

    /** Listen unter „Verzeichnis“ (Wunsch des Nutzers, 14.12.2026) */
    public const VERZEICHNIS = ['Case', 'Task', 'Meeting', 'Document', 'Account', 'Contact'];

    /**
     * Die Organisations-Menüpunkte durch „Organisation“ an der Stelle des ersten ersetzen (sonst ans Ende).
     *
     * @param list<string|object> $tabList
     * @return list<string|object>
     */
    public static function organisation(array $tabList): array
    {
        return self::zusammenfassen($tabList, self::ORGANISATION, 'BetreuungOrganisation');
    }

    /**
     * Menüpunkte durch einen Punkt (Seite mit Reitern) an der Stelle des ersten ersetzen (sonst ans Ende), nicht doppelt.
     *
     * @param list<string|object> $tabList
     * @param list<string> $punkte
     * @return list<string|object>
     */
    public static function zusammenfassen(array $tabList, array $punkte, string $ziel): array
    {
        $ist = fn ($t) => is_string($t) && in_array($t, $punkte, true);
        $bleibt = fn ($t) => !$ist($t) && $t !== $ziel;
        $stelle = array_key_first(array_filter($tabList, $ist));
        $ohne = array_values(array_filter($tabList, $bleibt));
        $vorher = $stelle === null ? count($ohne) : count(array_filter(array_slice($tabList, 0, $stelle), $bleibt));
        array_splice($ohne, $vorher, 0, [$ziel]);

        return $ohne;
    }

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

        // Einmalig (1.47.2): Vergütungsabrechnungen, Registrierung, Vertretungen, Auswertungen → ein Menüpunkt „Organisation“;
        // dabei auch „Abrechnungsvorlagen“ entfernen, die Einstellungen bis 1.47.1 wieder eintrug (steht unter „Vorlagen“).
        $organisationNeu = !$config->get('betreuungOrganisationsMenue');

        if ($organisationNeu) {
            $neu = self::organisation($neu);
            in_array('BetreuungVorlagen', $neu, true) && $neu = array_values(array_diff($neu, ['BetreuungAbrechnungsvorlage']));
            $configWriter->set('betreuungOrganisationsMenue', true);
        }

        // Einmalig (Dezember 2026): Vorgänge, Aufgaben, Kontaktnachweise, Dokumente, Institutionen, Kontakte → „Verzeichnis“
        $verzeichnisNeu = !$config->get('betreuungVerzeichnisMenue');

        if ($verzeichnisNeu) {
            $neu = self::zusammenfassen($neu, self::VERZEICHNIS, 'BetreuungVerzeichnis');
            $configWriter->set('betreuungVerzeichnisMenue', true);
        }

        if ($neu !== $tabList || $menueNeu || $registrierungNeu || $unterwegsNeu || $organisationNeu || $verzeichnisNeu) {
            $configWriter->set('tabList', $neu);
            $configWriter->save();
        }
    }
}
