<?php
/*
 * Tests: Stammdaten der betreuten Person (Aktennummer, persönliche Angaben, Betreuungsart, Gesundheit/Soziales,
 * Status). Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/stammdaten-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

$t = EspoTest::start();
$em = $t->em();
$m = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer()->get('metadata');

$werte = [
    'staatsangehoerigkeit' => 'deutsch', 'familienstand' => 'Verwitwet', 'sterbedatum' => '2026-11-30',
    'betreuungsart' => 'Vorläufig', 'biografie' => 'Geboren in Rheine, Tischlerin.',
    'pflegegrad' => '3', 'gdb' => 80, 'merkzeichen' => ['G', 'B'], 'vorsorgevollmachtOrt' => 'Zentrales Vorsorgeregister',
];
$a = $t->person($werte);
$b = $t->person(['lastName' => 'Zweite']);
$geladen = $em->getEntityById('Betreuter', $a->getId());

foreach ($werte as $feld => $soll) {
    check("Feld $feld gespeichert", $geladen->get($feld), $soll);
}

check('Aktennummer vergeben', (int) $geladen->get('aktennummer') > 0, true);
check('Aktennummer fortlaufend', (int) $em->getEntityById('Betreuter', $b->getId())->get('aktennummer') > (int) $geladen->get('aktennummer'), true);
check('Status: neue Werte', array_values(array_intersect(['Aktiv', 'Ruhend', 'Aufgehoben', 'Abgegeben', 'Verstorben', 'Archiviert'],
    $m->get('entityDefs.Betreuter.fields.status.options'))), ['Aktiv', 'Ruhend', 'Aufgehoben', 'Abgegeben', 'Verstorben', 'Archiviert']);
check('Status „Beendet“ gibt es nicht mehr', in_array('Beendet', $m->get('entityDefs.Betreuter.fields.status.options'), true), false);
check('Bestand: keine Person mehr „Beendet“', $em->getRDBRepository('Betreuter')->where(['status' => 'Beendet'])->count(), 0);

$t->ende();
fertig();
