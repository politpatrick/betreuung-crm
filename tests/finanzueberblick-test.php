<?php
/*
 * Tests (Plan 24): „Finanzen auf einen Blick“ – Einkommensarten aus den laufenden Einnahmen (Leistungsart, sonst
 * Kategorie), Schulden mit Pfändung/Insolvenz aus den Verbindlichkeiten, P-Konto aus den Konten; Leistungsart für
 * vorhandene Einnahmen aus dem Namen, nur wenn eindeutig. Gegen EspoCRM, alles wird zurückgerollt.
 * Aufruf: php tests/finanzueberblick-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Finanzen\Leistungsart;
use Espo\Modules\Betreuung\Tools\Finanzen\Ueberblick;

$t = EspoTest::start();
$em = $t->em();
$heute = date('Y-m-d');

$p = $t->person(['lastName' => 'Überblick']);
$zahlung = fn (array $w) => $em->createEntity('BetreuungZahlung', $w + ['betreuterId' => $p->getId(), 'turnus' => 'monatlich',
    'beginn' => '2025-01-01']);
$zahlung(['name' => 'Rente DRV', 'richtung' => 'Einnahme', 'betrag' => 1200, 'leistungsart' => 'Altersrente', 'kategorie' => 'Lohn, Rente, Sozialleistungen']);
$zahlung(['name' => 'Wohngeld Stadt', 'richtung' => 'Einnahme', 'betrag' => 900, 'turnus' => 'vierteljährlich', 'leistungsart' => 'Wohngeld']);
$zahlung(['name' => 'Flohmarkt', 'richtung' => 'Einnahme', 'betrag' => 50, 'kategorie' => 'Sonstige Einkünfte']);
$zahlung(['name' => 'Rente alt', 'richtung' => 'Einnahme', 'betrag' => 999, 'leistungsart' => 'Altersrente', 'ende' => '2025-06-30']);
$zahlung(['name' => 'Miete', 'richtung' => 'Ausgabe', 'betrag' => 600, 'kategorie' => 'Miete oder Heimkosten']);

$posten = fn (array $w) => $em->createEntity('BetreuungVermoegen', $w + ['betreuterId' => $p->getId()]);
$posten(['name' => 'Girokonto Sparkasse', 'art' => 'Girokonto', 'seite' => 'Vermögen', 'pKonto' => true]);
$posten(['name' => 'Sparbuch', 'art' => 'Sparkonto', 'seite' => 'Vermögen']);
$inkasso = $posten(['name' => 'Inkasso Nord', 'art' => 'Schulden', 'seite' => 'Verbindlichkeit', 'titel' => 'Kontopfändung']);
$em->createEntity('BetreuungVermoegensstand', ['postenId' => $inkasso->getId(), 'stichtag' => '2026-01-01', 'betrag' => 1500]);
$posten(['name' => 'Versandhaus', 'art' => 'Schulden', 'seite' => 'Verbindlichkeit', 'titel' => 'Insolvenzverfahren']);
$posten(['name' => 'Altschuld', 'art' => 'Schulden', 'seite' => 'Verbindlichkeit', 'aufgeloestAm' => '2025-01-31']);

$u = $t->create(Ueberblick::class)->fuer($p, $heute);
check('Einkommensarten, größte zuerst, ohne beendete und Ausgaben', $u['einkommen'],
    [['art' => 'Altersrente', 'monatlich' => 1200.0], ['art' => 'Wohngeld', 'monatlich' => 300.0], ['art' => 'Sonstige Einkünfte', 'monatlich' => 50.0]]);
check('Summe Einkommen', $u['einkommenSumme'], 1550.0);
check('Schulden: offene Verbindlichkeiten, Summe aus bekannten Ständen', [$u['schulden']['anzahl'], $u['schulden']['summe']], [2, 1500.0]);
check('Pfändung und Insolvenz', [$u['schulden']['pfaendungen'], $u['schulden']['insolvenz']], [['Kontopfändung'], true]);
check('P-Konto', [$u['pKonto'], $u['girokontenOhnePKonto']], [['Girokonto Sparkasse'], []]);

$leer = $t->create(Ueberblick::class)->fuer($t->person(['lastName' => 'Ohne Finanzen']), $heute);
check('ohne Daten', [$leer['einkommen'], $leer['schulden']['anzahl'], $leer['pKonto']], [[], 0, []]);

check('Leistungsart aus dem Namen', array_map(fn ($n) => Leistungsart::ausName($n), [
    'Altersrente DRV', 'Rente wegen voller Erwerbsminderung', 'Grundsicherung Sozialamt', 'Bürgergeld Jobcenter', 'Wohngeld',
    'Werkstattlohn WfbM', 'Rente', 'Kindergeld und Wohngeld', 'Flohmarkt',
]), ['Altersrente', 'Erwerbsminderungsrente', 'Grundsicherung im Alter/bei Erwerbsminderung', 'Bürgergeld', 'Wohngeld',
    'Werkstattlohn', null, null, null]);

$t->ende();
fertig();
