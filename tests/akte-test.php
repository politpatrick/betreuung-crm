<?php
/*
 * Tests: Akte drucken und ausgliedern (Plan 2c.9) – Aktenauszug als HTML je gewähltem Bereich (Stammdaten, Stammblatt,
 * Beteiligte, Ziele, Finanzen, Vorgänge/Aufgaben, Kontakte, Dokumente), Übergabepaket als ZIP mit JSON-Daten, Auszug,
 * Dokumentdateien und Liesmich. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/akte-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Akte\Aktenauszug;
use Espo\Modules\Betreuung\Tools\Akte\Aktenpaket;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;

$t = EspoTest::start();
$em = $t->em();
$p = $t->person(['firstName' => 'Anna', 'lastName' => 'Akte', 'geburtsort' => 'Teststadt', 'pflegegrad' => '3', 'sichtGut' => 'Der Garten']);
$em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'wohnen', 'merkmal' => 'Wohnform, Vermieter / Einrichtung', 'istStand' => 'Mietwohnung 2. OG']);
$em->createEntity('BetreuungAngabe', ['betreuterId' => $p->getId(), 'art' => 'diagnose', 'name' => 'Nicht näher bezeichnete Demenz', 'code' => 'F03']);
$em->createEntity('BetreuungZiel', ['betreuterId' => $p->getId(), 'bereich' => 'wohnen', 'merkmal' => 'Wohnform, Vermieter / Einrichtung', 'name' => 'Wohnung erhalten']);
$kasse = $em->createEntity('Account', ['name' => 'Test-Kasse Akte', 'phoneNumber' => '0123 999']);
$t->create(Beteiligte::class)->setzen($p, 'Account', $kasse->getId(), ['rolle' => 'Krankenkasse', 'aktenzeichen' => 'KV-1']);
$em->createEntity('BetreuungZahlung', ['betreuterId' => $p->getId(), 'name' => 'Altersrente', 'richtung' => 'Einnahme', 'betrag' => 1100,
    'turnus' => 'monatlich', 'beginn' => date('Y-m-d', strtotime('-1 month')), 'kategorie' => 'Lohn, Rente, Sozialleistungen']);
$vg = $em->createEntity('Case', ['name' => 'Rentenversicherung (Test)', 'status' => 'Offen', 'betreuterId' => $p->getId()]);
$em->createEntity('Task', ['name' => 'Rentenbescheid prüfen', 'status' => 'Not Started', 'parentType' => 'Case', 'parentId' => $vg->getId(),
    'betreuterId' => $p->getId(), 'dateEndDate' => date('Y-m-d', strtotime('+7 days'))]);
$em->createEntity('Meeting', ['name' => 'Hausbesuch', 'status' => 'Held', 'kontaktart' => 'Hausbesuch', 'parentType' => 'Betreuter', 'parentId' => $p->getId(),
    'dateStart' => date('Y-m-d 09:00:00', strtotime('-3 days')), 'dateEnd' => date('Y-m-d 10:00:00', strtotime('-3 days'))]);
$att = $em->createEntity('Attachment', ['name' => 'Rentenbescheid.pdf', 'type' => 'application/pdf', 'role' => 'Attachment', 'contents' => '%PDF-1.4 Test']);
$em->createEntity('Document', ['name' => 'Rentenbescheid 2026', 'fileId' => $att->getId(), 'status' => 'Active', 'betreuteIds' => [$p->getId()],
    'dokumentDatum' => '2026-03-01', 'richtung' => 'Eingang']);

$a = $t->create(Aktenauszug::class);
check('Bereiche zur Auswahl', array_keys($a->bereiche()), ['stammdaten', 'stammblatt', 'beteiligte', 'ziele', 'finanzen', 'vorgaenge', 'kontakte', 'dokumente']);
$html = $a->html($p, array_keys($a->bereiche()));
$text = html_entity_decode(strip_tags($html));
check('Kopf und Abschnitte', [str_contains($text, 'Aktenauszug – Anna Akte'), substr_count($html, '<h2>')], [true, 8]);
check('Stammdaten mit Feldbereichen', [str_contains($text, 'Teststadt'), str_contains($text, 'Der Garten')], [true, true]);
check('Stammblatt mit Feldern, Angaben, Einschätzung', [str_contains($text, 'Pflegegrad 3'), str_contains($text, 'F03 Nicht näher bezeichnete Demenz'),
    str_contains($text, 'Mietwohnung 2. OG')], [true, true, true]);
check('Beteiligte, Ziele, Finanzen', [str_contains($text, 'Test-Kasse Akte'), str_contains($text, 'KV-1'), str_contains($text, 'Wohnung erhalten'),
    str_contains($text, 'Altersrente'), str_contains($text, '1.100,00')], [true, true, true, true, true]);
check('Vorgänge, Aufgaben, Kontakte, Dokumente', [str_contains($text, 'Rentenversicherung (Test)'), str_contains($text, 'Rentenbescheid prüfen'),
    str_contains($text, 'Hausbesuch'), str_contains($text, 'Rentenbescheid 2026')], [true, true, true, true]);
check('nur gewählte Bereiche', substr_count($a->html($p, ['ziele']), '<h2>'), 1);
check('HTML-sicher', str_contains($a->html($p, ['stammdaten']), '<script'), false);

$konto = $em->createEntity('BetreuungVermoegen', ['name' => 'Girokonto Akte', 'art' => 'Girokonto', 'seite' => 'Vermögen', 'betreuterId' => $p->getId()]);
$em->createEntity('BetreuungBuchung', ['postenId' => $konto->getId(), 'datum' => '2026-03-02', 'betrag' => -45.5, 'gegenseite' => 'Apotheke Akte']);
$zip = $t->create(Aktenpaket::class)->zip($p, true);
$z = new ZipArchive();
$z->open($zip);
$namen = [];
for ($i = 0; $i < $z->numFiles; $i++) {
    $namen[] = $z->getNameIndex($i);
}
check('Paket: Liesmich, Auszug, Daten', array_values(array_intersect(['LIESMICH.txt', 'aktenauszug.html', 'daten/person.json', 'daten/beteiligte.json',
    'daten/vorgaenge.json', 'daten/aufgaben.json', 'daten/dokumente.json', 'daten/zahlungen.json', 'daten/ziele.json', 'daten/angaben.json'], $namen)),
    ['LIESMICH.txt', 'aktenauszug.html', 'daten/person.json', 'daten/beteiligte.json', 'daten/vorgaenge.json', 'daten/aufgaben.json',
        'daten/dokumente.json', 'daten/zahlungen.json', 'daten/ziele.json', 'daten/angaben.json']);
$person = json_decode($z->getFromName('daten/person.json'), true);
check('Person als JSON', [$person['lastName'] ?? null, $person['geburtsort'] ?? null, array_key_exists('briefAntworten', $person)], ['Akte', 'Teststadt', false]);
$bet = json_decode($z->getFromName('daten/beteiligte.json'), true);
check('Beteiligte mit Rolle und Stammdaten', [$bet[0]['rolle'] ?? null, $bet[0]['aktenzeichen'] ?? null, $bet[0]['stammdaten']['phoneNumber'] ?? null], ['Krankenkasse', 'KV-1', '0123 999']);
$doks = json_decode($z->getFromName('daten/dokumente.json'), true);
$verm = json_decode($z->getFromName('daten/vermoegen.json'), true);
check('Kontobewegungen im Paket', array_column(array_values(array_filter($verm, fn ($v) => $v['name'] === 'Girokonto Akte'))[0]['buchungen'] ?? [], 'gegenseite'),
    ['Apotheke Akte']);
check('Dokument mit Datei im Paket', [$doks[0]['name'] ?? null, $z->getFromName($doks[0]['datei'] ?? 'x')], ['Rentenbescheid 2026', '%PDF-1.4 Test']);
$z->close();
unlink($zip);
$ohne = $t->create(Aktenpaket::class)->zip($p, false);
$z->open($ohne);
check('ohne Dokumentdateien', [$z->locateName('daten/dokumente.json') !== false, count(array_filter(range(0, $z->numFiles - 1), fn ($i) => str_starts_with($z->getNameIndex($i), 'dokumente/')))], [true, 0]);
$z->close();
unlink($ohne);

$t->ende();
fertig();
