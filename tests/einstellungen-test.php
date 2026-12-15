<?php
/*
 * Tests: Grundeinstellungen nach der Installation – Datum überall als 31.12.2026, auch in Listen und Detailansichten
 * (kein „lesbares Datum“ wie „10 Sep, 2025“), Uhrzeit 24 Stunden; Freitext, der zur Auswahl wurde, bleibt als Wert erhalten. Aufruf: php tests/einstellungen-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Utils\Config;
use Espo\Modules\Betreuung\Migration\FreitextInAuswahl;
use Espo\Modules\Betreuung\Migration\Menue;

$t = EspoTest::start();
$config = $t->create(Config::class);

check('Datumsformat', $config->get('dateFormat'), 'DD.MM.YYYY');
check('Uhrzeit 24 Stunden', $config->get('timeFormat'), 'HH:mm');
check('kein lesbares Datum in Listen', $config->get('readableDateFormatDisabled'), true);

check('Freitext → Auswahl: fehlende Werte ergänzt, leere und vorhandene nicht', FreitextInAuswahl::fehlend(
    ['', 'evangelisch', ' Neuapostolisch ', 'Neuapostolisch', 'Zeugen Jehovas'], ['', 'evangelisch', 'keine']), ['Neuapostolisch', 'Zeugen Jehovas']);
check('Auswahl Religion und Staatsangehörigkeit erweiterbar', [
    $t->create(\Espo\Core\Utils\Metadata::class)->get(['entityDefs', 'Betreuter', 'fields', 'religion', 'type']),
    $t->create(\Espo\Core\Utils\Metadata::class)->get(['entityDefs', 'Betreuter', 'fields', 'staatsangehoerigkeit', 'erweiterbar'])], ['enum', true]);

$trenner = (object) ['type' => 'divider', 'text' => 'Büro'];
check('Menü: vier Punkte → „Organisation“ an der Stelle des ersten', Menue::organisation(['Betreuter', 'Case', 'BetreuungAbrechnung', 'Task',
    'BetreuungVorlagen', 'BetreuungRegistrierung', 'BetreuungVertretung', 'BetreuungAuswertung', $trenner, 'User']),
    ['Betreuter', 'Case', 'BetreuungOrganisation', 'Task', 'BetreuungVorlagen', $trenner, 'User']);
check('Menü ohne diese Punkte: „Organisation“ ans Ende, nicht doppelt', Menue::organisation(['Betreuter', 'BetreuungOrganisation']),
    ['Betreuter', 'BetreuungOrganisation']);
check('Menü nach der Installation', [in_array('BetreuungOrganisation', $config->get('tabList'), true),
    array_values(array_intersect([...Menue::ORGANISATION, 'BetreuungAbrechnungsvorlage'], $config->get('tabList')))], [true, []]);

// Verzeichnis (Wunsch 14.12.2026): Vorgänge, Aufgaben, Kontaktnachweise, Dokumente, Institutionen, Kontakte → ein Punkt
check('Menü: sechs Listen → „Verzeichnis“ an der Stelle der ersten', Menue::zusammenfassen(['BetreuungPosteingang', 'Betreuter',
    'BetreuungUnterwegs', 'Case', 'BetreuungOrganisation', 'Task', 'Calendar', 'Meeting', 'Email', 'Account', 'Contact', 'Document',
    'BetreuungVorlagen'], Menue::VERZEICHNIS, 'BetreuungVerzeichnis'),
    ['BetreuungPosteingang', 'Betreuter', 'BetreuungUnterwegs', 'BetreuungVerzeichnis', 'BetreuungOrganisation', 'Calendar', 'Email',
        'BetreuungVorlagen']);
check('Menü nach der Installation: Verzeichnis statt der sechs Listen', [in_array('BetreuungVerzeichnis', $config->get('tabList'), true),
    array_values(array_intersect(Menue::VERZEICHNIS, $config->get('tabList')))], [true, []]);

check('Menü: Reihenfolge wie die Tabs der App, eigene Punkte dahinter', Menue::ordnen(['BetreuungPosteingang', 'Betreuter',
    'BetreuungUnterwegs', 'BetreuungVerzeichnis', 'Eigenes', 'BetreuungOrganisation', 'Calendar', 'Email', 'BetreuungVorlagen']),
    ['BetreuungPosteingang', 'Email', 'Betreuter', 'BetreuungUnterwegs', 'Calendar', 'BetreuungVerzeichnis', 'BetreuungOrganisation',
        'BetreuungVorlagen', 'Eigenes']);
check('Menü ohne E-Mail: nichts hinzugefügt', Menue::ordnen(['Calendar', 'Betreuter']), ['Betreuter', 'Calendar']);

$t->ende();
fertig();
