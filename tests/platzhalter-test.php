<?php
/*
 * Tests: Platzhalter-Übersicht (2c.3) – alle Platzhalter einer Person nach Gruppen, mit Beispielwert; Listen mit ihren
 * Feldern und Anzahl. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/platzhalter-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Brief\PlatzhalterUebersicht;

$t = EspoTest::start();
$u = $t->create(PlatzhalterUebersicht::class);

$l = $u->liste(['betreuter.name' => 'Erika', 'betreuter.geburtsort' => '', 'datum' => '08.12.2026',
    'einnahmen' => [['bezeichnung' => 'Rente', 'betrag' => '1.100,00'], ['bezeichnung' => 'Wohngeld', 'betrag' => '80,00']],
    'einnahmen.summe' => '1.180,00', 'merkmale.wohnen' => []]);
check('Gruppen in Reihenfolge', array_column($l, 'gruppe'), ['allgemein', 'betreuter', 'einnahmen', 'merkmale']);
check('Werte mit Platzhalter', $l[1]['eintraege'], [['platzhalter' => '{{betreuter.geburtsort}}', 'wert' => ''],
    ['platzhalter' => '{{betreuter.name}}', 'wert' => 'Erika']]);
check('Liste mit Feldern und Anzahl', $l[2]['listen'], [['name' => 'einnahmen', 'anzahl' => 2,
    'felder' => [['platzhalter' => '{{einnahmen.bezeichnung}}', 'wert' => 'Rente'], ['platzhalter' => '{{einnahmen.betrag}}', 'wert' => '1.100,00']]]]);
check('Summe neben der Liste', $l[2]['eintraege'], [['platzhalter' => '{{einnahmen.summe}}', 'wert' => '1.180,00']]);
check('leere Liste ohne Felder', $l[3]['listen'], [['name' => 'merkmale.wohnen', 'anzahl' => 0, 'felder' => []]]);

$p = $t->person(['lastName' => 'Platzhalter', 'geburtsort' => 'Teststadt']);
$voll = $u->fuerPerson((object) ['betreuterId' => $p->getId()]);
$alle = array_merge(...array_map(fn ($g) => array_column($g['eintraege'], 'wert', 'platzhalter'), $voll));
check('echte Person: Feldwert', $alle['{{betreuter.geburtsort}}'] ?? null, 'Teststadt');
check('echte Person: viele Platzhalter', count($alle) > 150, true);

$t->ende();
fertig();
