<?php
/*
 * Tests: Grundeinstellungen nach der Installation – Datum überall als 31.12.2026, auch in Listen und Detailansichten
 * (kein „lesbares Datum“ wie „10 Sep, 2025“), Uhrzeit 24 Stunden. Aufruf: php tests/einstellungen-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Utils\Config;

$t = EspoTest::start();
$config = $t->create(Config::class);

check('Datumsformat', $config->get('dateFormat'), 'DD.MM.YYYY');
check('Uhrzeit 24 Stunden', $config->get('timeFormat'), 'HH:mm');
check('kein lesbares Datum in Listen', $config->get('readableDateFormatDisabled'), true);

$t->ende();
fertig();
