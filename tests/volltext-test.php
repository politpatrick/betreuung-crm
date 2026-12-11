<?php
/*
 * Tests: Volltextsuche auf der Seite Dokumente (Wunsch des Nutzers) – sucht im erkannten Text aller Dokumente in
 * paperless; der Textausschnitt zeigt das Suchwort hervorgehoben, alles andere maskiert; ohne paperless eine klare
 * Meldung. Gegen EspoCRM (paperless ist im Test aus), alles wird zurückgerollt. Aufruf: php tests/volltext-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Dokumente\Volltext;

$t = EspoTest::start();

check('Ausschnitt: Treffer hervorgehoben, HTML maskiert, Zeilen zusammengefasst',
    Volltext::ausschnitt("Die <b>Pflege</b>kasse\n\nzahlt <span class=\"match\">Zuzahlung</span> & mehr"),
    'Die &lt;b&gt;Pflege&lt;/b&gt;kasse zahlt <mark>Zuzahlung</mark> &amp; mehr');
check('Suche in Wortteilen: Sternchen je Wort, eigene Platzhalter und Wortgruppen unverändert', [
    Volltext::abfrage('Zuzahlung'), Volltext::abfrage('  Pflege  Bescheid '), Volltext::abfrage('Az. 12 XVII'),
    Volltext::abfrage('"Bescheid vom"'), Volltext::abfrage('Pflege*'), Volltext::abfrage('Pflege OR Wohngeld')],
    ['Zuzahlung*', 'Pflege* Bescheid*', 'Az* 12* XVII*', '"Bescheid vom"', 'Pflege*', 'Pflege OR Wohngeld']);
check('Ausschnitt aus dem Text, wenn paperless keinen liefert: um das erste Wort, markiert, gekürzt', Volltext::auszugAus(
    str_repeat('Vorspann ', 20) . "Befreit von der <Zuzahlung> bis 31.12.\n" . str_repeat('Nachspann ', 20), ['zuzahl']),
    '… Vorspann Vorspann Vorspann Vorspann Vorspann Vorspann Vorspann Befreit von der &lt;<mark>Zuzahl</mark>ung&gt; bis 31.12. Nachspann Nachspann Nachspann Nachspann Nachspann Nachspann Nachspann Nachspan …');
check('Ausschnitt aus dem Text: Wort fehlt → leer', Volltext::auszugAus('nichts davon', ['zuzahl']), '');
check('Ausschnitt: leer bleibt leer', Volltext::ausschnitt(null), '');

$r = $t->create(Volltext::class)->suche('Bescheid', 1);
check('ohne paperless: Hinweis statt Fehler', [$r['enabled'], $r['liste']], [false, []]);

$t->ende();
fertig();
