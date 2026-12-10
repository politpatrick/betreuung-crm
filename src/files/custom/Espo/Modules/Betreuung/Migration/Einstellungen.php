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
 * Grundeinstellungen: Menü bei der ersten Installation (Zeitzone, Wochenbeginn), Vertrieb und Marketing aus Menü,
 * Schnellerfassung und Suche, Name und Logo der Anwendung, deutsches Datumsformat ohne „lesbares Datum“,
 * Standard-Dashboard, Menüpunkte der Vergütung (Upgrade 1.6).
 */
class Einstellungen implements Schritt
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

        if (!in_array('Betreuter', $tabList, true)) {
            // Erste Installation: Menü für ein Betreuungsbüro; Leads, Verkaufschancen, Kampagnen ausgeblendet.
            $configWriter->set('tabList', [
                'BetreuungPosteingang', 'Betreuter', 'Case', 'Task', 'Calendar', 'Meeting', 'Email',
                (object) ['type' => 'divider', 'text' => 'Adressbuch', 'id' => 'btAdr'],
                'Account', 'Contact', 'Document',
                (object) ['type' => 'divider', 'text' => 'Büro', 'id' => 'btBuero'],
                'User', 'Team',
            ]);

            if ($config->get('timeZone') === 'UTC') {
                $configWriter->set('timeZone', 'Europe/Berlin');
            }

            if ($config->get('weekStart') === 0) {
                $configWriter->set('weekStart', 1);
            }

            $configWriter->save();
        } elseif (!in_array('BetreuungPosteingang', $tabList, true)) {
            // Upgrade von 1.0.x: Posteingang vor „Betreute Personen“.
            $pos = array_search('Betreuter', $tabList, true);
            array_splice($tabList, $pos === false ? 0 : $pos, 0, ['BetreuungPosteingang']);
            $configWriter->set('tabList', $tabList);
            $configWriter->save();
        }

        // Vertrieb und Marketing gibt es nicht (Objekte abgeschaltet): aus Schnellerfassung, Suche und Menü nehmen
        $abgeschaltet = ['Opportunity', 'Lead', 'Campaign', 'TargetList', 'MassEmail'];

        foreach (['tabList', 'quickCreateList', 'globalSearchEntityList'] as $liste) {
            $werte = $config->get($liste) ?? [];
            $ohne = array_values(array_filter($werte, fn ($w) => !in_array($w, $abgeschaltet, true)));

            if ($ohne !== $werte) {
                $configWriter->set($liste, $ohne);
                $configWriter->save();
            }
        }

        // Name der Anwendung (Browser-Tab, Anmeldeseite), sofern noch der von EspoCRM
        if (in_array($config->get('applicationName'), [null, '', 'EspoCRM'], true)) {
            $configWriter->set('applicationName', 'Betreuung');
            $configWriter->save();
        }

        // Datum als 31.12.2026 und Uhrzeit 24 Stunden, auch in Listen und Detailansichten statt „10 Sep, 2025“
        // (lesbares Datum von EspoCRM aus). Nur gesetzt, solange noch die Vorgabe von EspoCRM gilt.
        $datum = ['dateFormat' => [['MM/DD/YYYY', null], 'DD.MM.YYYY'], 'timeFormat' => [['hh:mm a', 'hh:mma', null], 'HH:mm'],
            'readableDateFormatDisabled' => [[null], true]];

        foreach ($datum as $name => [$vorgaben, $wert]) {
            if (in_array($config->get($name), $vorgaben, true)) {
                $configWriter->set($name, $wert);
                $configWriter->save();
            }
        }

        // Logo der Anmeldeseite (in der Leiste je Theme über metadata/themes); ein Firmenlogo hat Vorrang
        if (!$config->get('logoSrc')) {
            $configWriter->set('logoSrc', 'client/custom/modules/betreuung/img/logo.png');
            $configWriter->save();
        }

        // Thema „Betreuung“ (Plan 36) einmalig als Standard; wer danach ein anderes wählt, behält es
        if (!$config->get('betreuungThemaStandard')) {
            $configWriter->set('theme', 'Betreuung');
            $configWriter->set('betreuungThemaStandard', true);
            $configWriter->save();
        }

        // Standard-Dashboard für neue Benutzer (nur statt des unveränderten Dashboards von EspoCRM)
        $ids = array_column(json_decode(json_encode($config->get('dashboardLayout') ?? []), true)[0]['layout'] ?? [], 'id');

        if (!$ids || in_array('default-activities', $ids, true)) {
            [$layout, $optionen] = $this->dashboard();
            $configWriter->set('dashboardLayout', $layout);
            $configWriter->set('dashletsOptions', $optionen);
            $configWriter->save();
        }

        $tabList = $config->get('tabList') ?? [];

        // Upgrade auf 1.6 (nur von davor): Abrechnungen nach den Vorgängen, Vorlagen ans Ende (Büro). Seit „Vorlagen“ und
        // „Organisation“ (Menue) stehen beide dort – dann nichts mehr eintragen.
        if (!array_intersect(['BetreuungAbrechnung', 'BetreuungAbrechnungsvorlage', 'BetreuungVorlagen', 'BetreuungOrganisation'], $tabList)) {
            $pos = array_search('Case', $tabList, true);
            array_splice($tabList, $pos === false ? count($tabList) : $pos + 1, 0, ['BetreuungAbrechnung']);
            $tabList[] = 'BetreuungAbrechnungsvorlage';
            $configWriter->set('tabList', $tabList);
            $configWriter->save();
        }
    }

    /**
     * Zwei Spalten: links Aufgaben (nach Fälligkeit) und Kalender, rechts offene Vorgänge und E-Mails.
     *
     * @return array{0: array<int, mixed>, 1: object}
     */
    private function dashboard(): array
    {
        $layout = [(object) ['name' => 'My Espo', 'layout' => [
            (object) ['id' => 'bt-aufgaben', 'name' => 'Tasks', 'x' => 0, 'y' => 0, 'width' => 2, 'height' => 4],
            (object) ['id' => 'bt-vorgaenge', 'name' => 'Cases', 'x' => 2, 'y' => 0, 'width' => 2, 'height' => 4],
            (object) ['id' => 'bt-kalender', 'name' => 'Calendar', 'x' => 0, 'y' => 4, 'width' => 2, 'height' => 4],
            (object) ['id' => 'bt-emails', 'name' => 'Emails', 'x' => 2, 'y' => 4, 'width' => 2, 'height' => 4],
        ]]];

        $zeilen = fn (array ...$r) => (object) ['rows' => array_map(fn ($z) => array_map(fn ($f) => (object) $f, $z), $r)];

        $optionen = (object) [
            'bt-aufgaben' => (object) [
                'title' => 'Meine Aufgaben', 'orderBy' => 'dateUpcoming', 'order' => 'asc', 'displayRecords' => 10,
                'expandedLayout' => $zeilen([['name' => 'name', 'link' => true]],
                    [['name' => 'dateEnd', 'soft' => true], ['name' => 'betreuter'], ['name' => 'parent']]),
                'searchData' => (object) ['bool' => (object) ['onlyMy' => true], 'primary' => 'actualStartingNotInFuture'],
            ],
            'bt-vorgaenge' => (object) [
                'title' => 'Meine Vorgänge', 'orderBy' => 'modifiedAt', 'order' => 'desc', 'displayRecords' => 10,
                'expandedLayout' => $zeilen([['name' => 'name', 'link' => true]],
                    [['name' => 'betreuter'], ['name' => 'vorgangsart'], ['name' => 'status']]),
                'searchData' => (object) ['bool' => (object) ['onlyMy' => true], 'primary' => 'open'],
            ],
            'bt-kalender' => (object) [
                'title' => 'Kalender', 'mode' => 'basicWeek', 'enabledScopeList' => ['Meeting', 'Call', 'Task'],
            ],
            'bt-emails' => (object) [
                'title' => 'E-Mails', 'orderBy' => 'dateSent', 'order' => 'desc', 'displayRecords' => 10,
            ],
        ];

        return [$layout, $optionen];
    }
}
