<?php
/*
 * Tests: Export für die Buchhaltung (Plan 2c.11) – Übersicht der Vergütungsabrechnungen und Buchungsliste der
 * Zahlungseingänge als CSV (Semikolon, Dezimalkomma, UTF-8 mit BOM), Zeitraum nach Antrag, Festsetzung oder Zahlung,
 * Konten aus der Konfiguration. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/buchhaltung-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Verguetung\Buchhaltungsexport;

$t = EspoTest::start();
$em = $t->em();
$p = $t->person(['firstName' => 'Bert', 'lastName' => 'Buchung', 'aktenzeichen' => 'XVII 9/26']);
// nur gespeicherte Werte für den Export: ohne die Prüf- und Rechen-Hooks der Abrechnung
$abr = fn (array $w) => $em->createEntity('BetreuungAbrechnung', $w + ['betreuterId' => $p->getId(), 'name' => 'Test', 'art' => 'Berufsbetreuer'],
    [Espo\Core\ORM\Repository\Option\SaveOption::SKIP_HOOKS => true]);
$abr(['rechnungsnummer' => 'V-2026-001', 'status' => 'Bezahlt', 'zeitraumVon' => '2026-01-15', 'zeitraumBis' => '2026-04-14', 'antragAm' => '2026-04-20',
    'festgesetztAm' => '2026-05-10', 'bezahltAm' => '2026-05-28', 'summe' => 1234.5, 'summeStaatskasse' => 1234.5, 'summeBetreuter' => 0]);
$abr(['rechnungsnummer' => 'V-2026-002', 'status' => 'Bezahlt', 'zeitraumVon' => '2026-04-15', 'zeitraumBis' => '2026-07-14', 'antragAm' => '2026-07-20',
    'festgesetztAm' => '2026-08-03', 'bezahltAm' => '2026-08-20', 'summe' => 900, 'summeStaatskasse' => 600, 'summeBetreuter' => 300]);
$abr(['rechnungsnummer' => 'V-2026-003', 'status' => 'Beantragt', 'zeitraumVon' => '2026-07-15', 'zeitraumBis' => '2026-10-14', 'antragAm' => '2026-10-20', 'summe' => 880]);

$x = $t->create(Buchhaltungsexport::class);
$zeilen = fn (string $csv) => array_map(fn ($z) => str_getcsv($z, ';', '"', ''), array_values(array_filter(explode("\r\n", substr($csv, 3)))));

$csv = $x->uebersicht('2026-01-01', '2026-12-31', 'antrag');
check('UTF-8 mit BOM', substr($csv, 0, 3), "\xEF\xBB\xBF");
$z = $zeilen($csv);
check('Kopfzeile', $z[0], ['Rechnungsnummer', 'Antrag am', 'Festgesetzt am', 'Bezahlt am', 'Status', 'Betreute Person', 'Aktenzeichen', 'Zeitraum von',
    'Zeitraum bis', 'Art', 'Kostenträger', 'Betrag gesamt', 'davon Staatskasse', 'davon betreute Person']);
check('alle drei im Jahr nach Antrag', count($z) - 1, 3);
check('Zeile mit Dezimalkomma und deutschem Datum', $z[1], ['V-2026-001', '20.04.2026', '10.05.2026', '28.05.2026', 'Bezahlt', 'Bert Buchung', 'XVII 9/26',
    '15.01.2026', '14.04.2026', 'Berufsbetreuer', 'Staatskasse', '1234,50', '1234,50', '0,00']);
check('Kostenträger gemischt', $z[2][10], 'Staatskasse und betreute Person');
check('Zeitraum nach Zahlung', count($zeilen($x->uebersicht('2026-08-01', '2026-08-31', 'zahlung'))) - 1, 1);

$b = $zeilen($x->buchungen('2026-01-01', '2026-12-31', ['kontoBank' => '1200', 'kontoErloese' => '8100']));
check('Buchungsliste Kopf', $b[0], ['Datum', 'Belegnummer', 'Buchungstext', 'Betrag', 'Kostenträger', 'Konto', 'Gegenkonto']);
check('je Kostenträger eine Buchung, nur bezahlte', array_map(fn ($r) => [$r[0], $r[1], $r[3], $r[4], $r[5], $r[6]], array_slice($b, 1)), [
    ['28.05.2026', 'V-2026-001', '1234,50', 'Staatskasse', '1200', '8100'],
    ['20.08.2026', 'V-2026-002', '600,00', 'Staatskasse', '1200', '8100'],
    ['20.08.2026', 'V-2026-002', '300,00', 'betreute Person', '1200', '8100']]);
check('Buchungstext', $b[1][2], 'Vergütung Bert Buchung 15.01.2026–14.04.2026 (XVII 9/26)');
check('ohne Konten leer', $zeilen($x->buchungen('2026-05-01', '2026-05-31', []))[1][5], '');

$t->ende();
fertig();
