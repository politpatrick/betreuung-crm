<?php
/*
 * Tests: Grundeinstellungen nach der Installation – Datum überall als 31.12.2026, auch in Listen und Detailansichten
 * (kein „lesbares Datum“ wie „10 Sep, 2025“), Uhrzeit 24 Stunden; Freitext, der zur Auswahl wurde, bleibt als Wert erhalten. Aufruf: php tests/einstellungen-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Utils\Config;
use Espo\Modules\Betreuung\Migration\FreitextInAuswahl;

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

$t->ende();
fertig();
