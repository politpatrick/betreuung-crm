<?php
/*
 * Tests: Platzhalter für vorbefüllte Berichte (Berichtszeitraum, Aufgabenkreise, Einwilligungsvorbehalt, Kontakte,
 * Vorgänge, erledigte Aufgaben). Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/berichte-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Brief\BriefService;

$t = EspoTest::start();
$em = $t->em();

$p = $t->person(['lastName' => 'Bericht', 'bestellungsdatum' => '2025-03-01', 'fristenAngelegt' => true,
    'aufgabenkreise' => ['Vermögenssorge', 'Gesundheitssorge'], 'einwilligungsvorbehalt' => true,
    'einwilligungsvorbehaltUmfang' => 'Vermögenssorge', 'betreuungsart' => 'Endgültig']);

// Letzter erledigter Jahresbericht bis 01.03.2026 → Berichtszeitraum ab 02.03.2026
$em->createEntity('Task', ['name' => 'Jahresbericht', 'fristart' => 'Jahresbericht', 'status' => 'Completed',
    'dateEndDate' => '2026-03-01', 'parentType' => 'Betreuter', 'parentId' => $p->getId()]);
// Kontakte: einer vor, zwei im Zeitraum, einer geplant
foreach ([['2026-02-10 09:00:00', 'Held', 'Hausbesuch', 'Vor dem Zeitraum'], ['2026-04-07 08:00:00', 'Held', 'Hausbesuch', 'Wohnungsbesichtigung'],
          ['2026-09-15 12:00:00', 'Held', 'Klinik/Heim', 'Besuch im Krankenhaus'], ['2027-01-10 09:00:00', 'Planned', 'Im Büro', 'Geplant']] as [$d, $s, $art, $name]) {
    $em->createEntity('Meeting', ['name' => $name, 'status' => $s, 'kontaktart' => $art, 'dateStart' => $d,
        'dateEnd' => $d, 'parentType' => 'Betreuter', 'parentId' => $p->getId()]);
}
$em->createEntity('Call', ['name' => 'Rückfrage Rente', 'status' => 'Held', 'dateStart' => '2026-06-02 07:30:00',
    'dateEnd' => '2026-06-02 07:40:00', 'parentType' => 'Betreuter', 'parentId' => $p->getId()]);
// für die Person mit Dritten und Aktennotiz: Kooperation (6.2), nicht persönliche Kontakte
$amt = $em->createEntity('Account', ['name' => 'Bürgeramt Bericht']);
$em->createEntity('Meeting', ['name' => 'Ausweis beantragen', 'status' => 'Held', 'kontaktart' => 'Telefonat', 'mitWem' => 'für die Person',
    'gespraechspartnerType' => 'Account', 'gespraechspartnerId' => $amt->getId(), 'dateStart' => '2026-05-10 08:00:00',
    'dateEnd' => '2026-05-10 08:10:00', 'parentType' => 'Betreuter', 'parentId' => $p->getId()]);
$em->createEntity('Meeting', ['name' => 'Rücksprache Heimleitung', 'status' => 'Held', 'kontaktart' => 'Aktennotiz',
    'dateStart' => '2026-05-20 08:00:00', 'dateEnd' => '2026-05-20 08:00:00', 'parentType' => 'Betreuter', 'parentId' => $p->getId()]);
$em->createEntity('Case', ['name' => 'Jobcenter – Bürgergeld', 'vorgangsart' => 'Behörden und Sozialleistungen',
    'betreuterId' => $p->getId(), 'status' => 'Offen']);
$em->createEntity('Case', ['name' => 'Umzug ins Heim', 'vorgangsart' => 'Wohnen', 'betreuterId' => $p->getId(), 'status' => 'Abgeschlossen']);
$em->createEntity('Task', ['name' => 'Antrag Pflegegrad', 'fristart' => 'Antrag', 'status' => 'Completed',
    'dateEndDate' => '2026-05-20', 'parentType' => 'Betreuter', 'parentId' => $p->getId()]);

// Zahlungen zum Stichtag 02.12.2026
$em->createEntity('BetreuungZahlung', ['betreuterId' => $p->getId(), 'name' => 'Altersrente', 'richtung' => 'Einnahme',
    'betrag' => 1234.5, 'turnus' => 'monatlich', 'beginn' => '2025-01-01']);
$em->createEntity('BetreuungZahlung', ['betreuterId' => $p->getId(), 'name' => 'Haftpflicht', 'richtung' => 'Ausgabe',
    'betrag' => 60, 'turnus' => 'jährlich', 'beginn' => '2025-01-01', 'ende' => '2027-12-31']);

$w = $t->create(BriefService::class)->platzhalter((object) [
    'betreuterId' => $p->getId(), 'absender' => 'User:' . $em->getRDBRepository('User')->where(['type' => 'admin'])->findOne()->getId(),
    'empfaenger' => 'Betreuter:' . $p->getId(), 'betreff' => 'Jahresbericht', 'stichtag' => date('Y-m-d')]);  // heute: abgeschlossene Vorgänge zählen nach Änderungsdatum

check('Berichtszeitraum', $w['berichtszeitraum'] ?? null, '02.03.2026 bis ' . date('d.m.Y'));
check('Bestellt am', $w['betreuter.bestelltAm'] ?? null, '01.03.2025');
check('Aufgabenkreise', $w['betreuter.aufgabenkreise'] ?? null, 'Vermögenssorge, Gesundheitssorge');
check('Einwilligungsvorbehalt', $w['betreuter.einwilligungsvorbehalt'] ?? null, 'ja, für: Vermögenssorge');
check('Betreuungsart', $w['betreuter.betreuungsart'] ?? null, 'Endgültig');
check('Aktennummer', ($w['betreuter.aktennummer'] ?? '') !== '', true);
check('Kontakte im Zeitraum', $w['kontakte'] ?? null,
    "07.04.2026 Hausbesuch: Wohnungsbesichtigung\n02.06.2026 Telefon: Rückfrage Rente\n15.09.2026 Klinik/Heim: Besuch im Krankenhaus");
check('Zahl der Kontakte', $w['kontakte.anzahl'] ?? null, '3');
check('Kooperation mit Dritten und Aktennotizen (6.2), nicht unter Kontakte', [$w['kooperation'] ?? null, $w['kooperation.anzahl'] ?? null],
    ["10.05.2026 Telefonat mit Bürgeramt Bericht: Ausweis beantragen\n20.05.2026 Aktennotiz: Rücksprache Heimleitung", '2']);
check('offene Vorgänge', $w['vorgaenge.offen'] ?? null, 'Jobcenter – Bürgergeld (Behörden und Sozialleistungen)');
check('abgeschlossene Vorgänge', $w['vorgaenge.abgeschlossen'] ?? null, 'Umzug ins Heim (Wohnen)');
check('Einnahmen als Liste', array_column($w['einnahmen'] ?? [], 'anzeige'), ['Altersrente']);
check('Ausgabe mit Turnus', ($w['ausgaben'][0] ?? [])['anzeige'] ?? null, 'Haftpflicht (60,00 € jährlich)');
check('Monatsbetrag formatiert', ($w['ausgaben'][0] ?? [])['monatlich'] ?? null, '5,00');
check('Ende formatiert', ($w['ausgaben'][0] ?? [])['ende'] ?? null, '31.12.2027');
check('Summen und Saldo', [$w['einnahmen.summe'] ?? null, $w['ausgaben.summe'] ?? null, $w['zahlungen.saldo'] ?? null], ['1.234,50', '5,00', '1.229,50']);
check('letzte Tabellenzeile für die Formel', [$w['einnahmen.letzteZeile'] ?? null, $w['ausgaben.letzteZeile'] ?? null], ['2', '2']);
check('Stichtag', $w['stichtag'] ?? null, date('d.m.Y'));
check('erledigte Aufgaben im Zeitraum', $w['aufgaben.erledigt'] ?? null, '20.05.2026 Antrag: Antrag Pflegegrad');

$t->ende();
fertig();
