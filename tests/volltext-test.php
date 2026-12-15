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


// Liste „Dokumente“ an der Person (Wunsch 14.12.2026): Volltext nur in ihren Dokumenten; was nur in paperless liegt
// (Tag der Person, aber kein Dokument im CRM), zeigt ein Hinweis über der Liste
check('nur in paperless: ohne Dokument im CRM, neueste zuerst', Volltext::ohneDokument([
    ['id' => 3, 'title' => 'Alt', 'created' => '2026-10-01T00:00:00+02:00'],
    ['id' => 30, 'title' => 'E-Mail Jobcenter', 'created' => '2026-12-12T09:00:00+01:00'],
    ['id' => 14, 'title' => 'Bescheid', 'created' => '2026-11-24T00:00:00+01:00'],
], [14]), [
    ['id' => 30, 'titel' => 'E-Mail Jobcenter', 'datum' => '2026-12-12'],
    ['id' => 3, 'titel' => 'Alt', 'datum' => '2026-10-01'],
]);

// Volltext am Reiter „Dokumente“ (Wunsch 15.12.2026): grenzt die Liste darunter auf die passenden Dokumente ein; Treffer
// ohne Dokument im CRM stehen gesondert
check('Treffer aufteilen: Dokumente im CRM für die Liste, der Rest nur in paperless', Volltext::aufteilen([
    ['id' => 3, 'title' => 'Mietvertrag', 'created' => '2026-10-01T00:00:00+02:00'],
    ['id' => 30, 'title' => 'Mieterhöhung', 'created' => '2026-12-12T09:00:00+01:00'],
    ['id' => 14, 'title' => 'Nebenkosten', 'created' => '2026-11-24T00:00:00+01:00'],
], [3 => 'dok-a', 14 => 'dok-b']), ['ids' => ['dok-a', 'dok-b'], 'nurPaperless' => [['id' => 30, 'titel' => 'Mieterhöhung', 'datum' => '2026-12-12']]]);
check('Treffer ohne paperless: Hinweis statt Fehler', $t->create(Volltext::class)->treffer('Miete', 'Betreuter', $t->person()->getId()),
    ['enabled' => false, 'ids' => [], 'stellen' => [], 'nurPaperless' => []]);

$abgelehnt = function (string $scope) use ($t): bool {
    try {
        $t->create(Volltext::class)->treffer('Bescheid', $scope, 'gibt-es-nicht');
    } catch (Espo\Core\Exceptions\NotFound) {
        return true;
    }

    return false;
};
check('Volltext an unbekannter Person bzw. unbekanntem Vorgang: abgelehnt', [$abgelehnt('Betreuter'), $abgelehnt('Case')], [true, true]);
$p = $t->person();
check('nur in paperless ohne Verbindung: leer', $t->create(Volltext::class)->nurInPaperless('Betreuter', $p->getId()), []);
$falsch = false;
try {
    $t->create(Volltext::class)->nurInPaperless('Account', $p->getId());
} catch (Espo\Core\Exceptions\BadRequest) {
    $falsch = true;
}
check('nur Person und Vorgang als Bezug', $falsch, true);

$t->ende();
fertig();
