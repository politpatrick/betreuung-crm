<?php
/*
 * Tests: Stammblatt – jedes Feld der Person als Platzhalter {{betreuter.<feld>}} (Datum deutsch, Mehrfachauswahl mit
 * Komma, ja/nein, Verknüpfung mit Namen), interne Felder nicht; ausdrücklich gebaute Platzhalter haben Vorrang.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/stammblatt-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Brief\BriefService;

$t = EspoTest::start();
$em = $t->em();

$gericht = $em->createEntity('Account', ['name' => 'Amtsgericht Teststadt']);
$p = $t->person(['lastName' => 'Stammblatt', 'geburtsdatum' => '1950-04-03', 'geburtsort' => 'Teststadt', 'geburtsname' => 'Muster',
    'verstaendigung' => ['Leichte Sprache', 'Dolmetschen'], 'sprache' => 'Türkisch', 'vorsorgevollmacht' => 'vorhanden',
    'gutachtenAm' => '2026-02-01', 'einwilligungsvorbehalt' => false, 'gdb' => 80, 'betreuungsgerichtId' => $gericht->getId(),
    'sichtBelastung' => 'Die Schulden', 'paperlessTagId' => 42, 'krankenversichertennummer' => 'A123456789']);

$w = $t->create(BriefService::class)->platzhalter((object) ['betreuterId' => $p->getId(),
    'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId()]);

check('Textfeld', [$w['betreuter.geburtsort'] ?? null, $w['betreuter.geburtsname'] ?? null], ['Teststadt', 'Muster']);
check('Mehrfachauswahl mit Komma', $w['betreuter.verstaendigung'] ?? null, 'Leichte Sprache, Dolmetschen');
check('Auswahl', $w['betreuter.vorsorgevollmacht'] ?? null, 'vorhanden');
check('Datum deutsch', $w['betreuter.gutachtenAm'] ?? null, '01.02.2026');
check('Zahl', $w['betreuter.gdb'] ?? null, '80');
check('Verknüpfung mit Namen', $w['betreuter.betreuungsgericht'] ?? null, 'Amtsgericht Teststadt');
check('Sicht der Person', $w['betreuter.sichtBelastung'] ?? null, 'Die Schulden');
check('leeres Feld ist leer', $w['betreuter.allergien'] ?? null, '');
check('Fristen-Merker nicht', $w['betreuter.fristenAngelegt'] ?? 'fehlt', 'fehlt');
check('interne Felder nicht', array_key_exists('betreuter.paperlessTagId', $w), false);
check('gebaute Platzhalter haben Vorrang', [$w['betreuter.geburtsdatum'], $w['betreuter.einwilligungsvorbehalt']], ['03.04.1950', 'nein']);
check('nur Zeichenketten oder Listen', array_filter($w, fn ($x) => !is_string($x) && !is_array($x)), []);

$t->ende();
fertig();
